import { Fragment, useState } from 'react';
import { api, downloadCsv, fdate, ftime, presets, rp, tr, typeName, useAct, useApp, useData, ymd } from '../lib.js';
import { Confirm, Field, Modal, Money, Range, Receipt, Search, Seg, Skeleton } from '../ui.jsx';
import { DiffTag, ShiftReceipt, diffText, diffs } from '../Shift.jsx';

/** Transaksi lama yang dibatalkan sebelum ada refund tetap tertulis Voided. */
const saleStatus = (o) => (o.status === 'void' ? ['fail', o.refund ? 'Refunded' : 'Voided'] : o.refund === 'menunggu' ? ['over', 'Refund pending'] : ['good', 'Paid']);

const day = (s) => s?.slice(0, 10), hour = (s) => s && ftime(s);
const cashNote = (r) => (r.source === 'penjualan' ? r.note.replace(/, (Tunai|Kartu)$/, (_, m) => ', ' + tr(m)) : r.note);
/** Cara bayar nontunai di daftar shift, termasuk yang sudah tidak dipakai tetapi ada di shift lama. */
const nonCash = (rows) => [...new Set(['QRIS', 'Kartu', ...rows.flatMap((s) => s.noncash.map((m) => m.method))])];
/** Isi CSV tiap tab: baris judul, lalu datanya. Angka ditulis polos supaya bisa dijumlahkan. */
const CSV = {
  kas: ['cash-book', (rows) => [['Date', 'Time', 'Category', 'Note', 'Account', 'Money in', 'Money out'],
    ...rows.map((r) => [day(r.at), hour(r.at), tr(r.category), cashNote(r), tr(r.account), r.kind === 'in' ? r.amount : '', r.kind === 'out' ? r.amount : ''])]],
  jual: ['sales', (rows) => [['Date', 'Time', 'Order', 'Type', 'Customer', 'Cashier', 'Menu', 'Subtotal', 'Discount', 'PB1', 'Total', 'Payment', 'Status', 'Refunded or voided on', 'Reason'],
    ...rows.map((o) => [day(o.paid_at), hour(o.paid_at), o.code, typeName(o), o.customer, o.cashier, o.items.map((i) => `${i.qty} ${[i.name, ...i.options.map((x) => x.name)].join(', ')}`).join(' | '), o.subtotal, o.discount, o.tax, o.total, tr(o.method), saleStatus(o)[1], day(o.voided_at), o.void_reason])]],
  shift: ['shifts', (rows) => [['Opened date', 'Opened time', 'Closed date', 'Closed time', 'Cashier', 'Closed by', 'Opening cash', ...['Tunai', ...nonCash(rows)].map(tr).flatMap((m) => [m + ' expected', m + ' counted', m + ' difference']), 'Note'],
    ...rows.map((s) => [day(s.opened_at), hour(s.opened_at), day(s.closed_at), hour(s.closed_at), s.cashier, s.closed_by, s.opening, ...[s, ...nonCash(rows).map((k) => s.noncash.find((m) => m.method === k))].flatMap((m) => (m && s.closed_at ? [m.expected, m.counted, m.diff] : ['', '', ''])), s.note])]],
};

export default function Laporan() {
  const { settings, can, refund, toast } = useApp();
  const [range, setRange] = useState(() => presets()[0].slice(1));
  const [tab, setTab] = useState('kas');
  const [q, setQ] = useState('');
  const [modal, setModal] = useState(null);
  const qs = `?from=${range[0]}&to=${range[1]}`;
  const [cash, reloadCash] = useData('/cash' + qs);
  const [sales, reloadSales] = useData('/sales' + qs);
  const [shifts, reloadShifts] = useData('/shifts' + qs);
  const reload = () => Promise.all([reloadCash(), reloadSales(), reloadShifts()]);
  if (!cash || !sales || !shifts) return <Skeleton />;
  // Setiap kata harus cocok di salah satu kolom, jadi "qris matcha" menemukan penjualan matcha yang dibayar QRIS.
  const words = q.toLowerCase().split(/\s+/).filter(Boolean);
  const hit = (...cells) => { const t = cells.join(' ').toLowerCase(); return words.every((w) => t.includes(w)); };
  const when = (at) => `${fdate(at)} ${ftime(at)} ${fdate(at, { weekday: 'long', month: 'long' })}`;
  const money = (n) => `${n} ${rp(n)}`;
  const kas = cash.rows.filter((r) => hit(tr(r.category), r.category, r.note, tr(r.account), r.account, r.kind === 'in' ? 'in masuk' : 'out keluar', money(r.amount), when(r.at)));
  const jual = sales.filter((o) => hit(o.code, typeName(o), o.customer, o.cashier, tr(o.method), o.method, saleStatus(o)[1], o.status === 'void' ? 'dibatalkan' : 'lunas', money(o.total), when(o.paid_at), ...o.items.flatMap((i) => [i.name, ...i.options.map((x) => x.name)])));
  const laci = shifts.filter((s) => hit(s.cashier, s.note, s.closed_at ? diffs(s).map((m) => tr(m.method) + ' ' + diffText(m.diff)).join(' ') : 'still open', when(s.opened_at)));
  const off = (rows, sign) => rows.reduce((a, s) => a + Math.max(0, sign * (s.diff || 0)), 0);
  const people = [...Map.groupBy(laci.filter((s) => s.closed_at), (s) => s.user_id).values()];
  const found = { kas, jual, shift: laci }[tab].length;
  const download = () => { const [name, build] = CSV[tab]; downloadCsv(`${name}_${range[0]}_${range[1]}.csv`, build({ kas, jual, shift: laci }[tab])); toast('CSV downloaded'); };
  const flow = (k) => kas.filter((r) => r.kind === k && r.source !== 'transfer').reduce((a, r) => a + r.amount, 0);
  const lunas = jual.filter((o) => o.status === 'paid'), scope = words.length ? 'Matching the search' : 'In this period';
  // Kelompokkan per hari; data sudah urut dari yang terbaru.
  const perDay = (rows, at) => { const m = new Map(); for (const r of rows) { const d = r[at].slice(0, 10); if (!m.has(d)) m.set(d, []); m.get(d).push(r); } return [...m]; };
  const dayName = (d) => (d === ymd() ? 'Today, ' : '') + fdate(d, { weekday: 'long', day: 'numeric', month: 'long' });
  const total = cash.balances.reduce((a, b) => a + b.balance, 0);
  return (
    <main>
      <header className="top"><h1>Reports</h1><div className="acts">
        <button type="button" className="btn small white" onClick={() => setModal({ transfer: true })}>Transfer funds</button>
        <button type="button" className="btn small white" onClick={() => setModal({ kind: 'in' })}>Record income</button>
        <button type="button" className="btn small main" onClick={() => setModal({ kind: 'out' })}>Record expense</button></div></header>
      <section className="kpis" aria-label="Balance">
        <div className="dark"><span>Current total balance</span><b>{rp(total)}</b><small>{cash.balances.map((b) => `${tr(b.name)} ${rp(b.balance)}`).join(', ')}</small></div>
        {tab === 'kas' ? <><div><span>Money in</span><b>{rp(flow('in'))}</b><small>{scope}</small></div><div><span>Money out</span><b>{rp(flow('out'))}</b><small>{scope}</small></div></>
          : tab === 'shift' ? <><div><span>Cash short</span><b>{rp(off(laci, -1))}</b><small>{scope}</small></div><div><span>Cash over</span><b>{rp(off(laci, 1))}</b><small>{scope}</small></div></>
          : <><div><span>Sales</span><b>{rp(lunas.reduce((a, o) => a + o.total, 0))}</b><small>{scope}</small></div><div><span>Paid transactions</span><b>{lunas.length}</b><small>{scope}</small></div></>}
      </section>
      <div className="between"><Seg label="View" value={tab} onChange={setTab} options={[['kas', 'Cash book'], ['jual', 'Sales'], ['shift', 'Shifts']]} /><Range value={range} onChange={setRange} /></div>
      <div className="find"><Search label={tab === 'kas' ? 'Search category, note, account, date, or amount' : tab === 'shift' ? 'Search cashier, note, or date' : 'Search item, number, customer, cashier, or payment method'} value={q} onChange={setQ} />{words.length > 0 && <span className="muted" role="status">{found} results</span>}<button type="button" className="btn small white" disabled={!found} onClick={download}>Download CSV</button></div>
      <div className="scroll card flush">
        {tab === 'kas' ? <><table><thead><tr><th>Time</th><th>Category</th><th className="hide-m">Note</th><th className="hide-m">Account</th><th className="r">Amount</th><th><span className="sr">Actions</span></th></tr></thead>
          <tbody>{perDay(kas, 'at').map(([d, rows]) => <Fragment key={d}><tr className="day"><th colSpan={6}>{dayName(d)}</th></tr>{rows.map((r) => <tr key={r.id}><td className="nw dim">{ftime(r.at)}</td><td><b>{tr(r.category)}</b></td><td className="hide-m">{cashNote(r)}</td><td className="hide-m">{tr(r.account)}</td><td className="r"><b className={r.kind === 'in' ? 'plus' : 'minus'}>{r.kind === 'in' ? '+' : '−'}{rp(r.amount)}</b></td><td className="r">{['manual', 'transfer'].includes(r.source) && <button type="button" className="link" onClick={() => setModal({ del: r })}>Delete</button>}</td></tr>)}</Fragment>)}</tbody></table>
          {!kas.length && <p className="empty">{words.length ? 'No matching entries in this period.' : 'No cash entries in this period.'}</p>}</>
        : tab === 'shift' ? <><table className="tight"><thead><tr><th>Opened</th><th>Cashier</th><th className="hide-m">Closed</th><th className="r hide-m">Opening cash</th><th className="r">Cash</th>{nonCash(laci).map((k) => <th key={k} className="r hide-m">{tr(k)}</th>)}</tr></thead>
          <tbody>{laci.map((s) => <tr key={s.id} className="pick" onClick={() => setModal({ shift: s })}><td className="nw dim">{fdate(s.opened_at)}, {ftime(s.opened_at)}</td><td><button type="button" className="cell">{s.cashier}</button></td><td className="nw dim hide-m">{s.closed_at ? `${fdate(s.closed_at)}, ${ftime(s.closed_at)}` : '-'}</td><td className="r hide-m">{rp(s.opening)}</td><td className="r">{s.closed_at ? <DiffTag diff={s.diff} /> : <span className="tag live">Still open</span>}</td>{nonCash(laci).map((k) => { const m = s.noncash.find((x) => x.method === k); return <td key={k} className="r hide-m">{m?.diff == null ? '-' : <DiffTag diff={m.diff} />}</td>; })}</tr>)}
            {people.length > 0 && <tr className="day"><th colSpan={5 + nonCash(laci).length}>Total difference per cashier</th></tr>}
            {people.map((rows) => <tr key={rows[0].user_id}><td className="dim nw">{rows.length} shifts</td><td><b>{rows[0].cashier}</b></td><td className="hide-m" colSpan={2}>{rows.filter((s) => diffs(s).some((m) => m.diff)).length} times off</td>{['Tunai', ...nonCash(laci)].map((k) => <td key={k} className={'r' + (k === 'Tunai' ? '' : ' hide-m')}><DiffTag diff={rows.reduce((a, s) => a + (diffs(s).find((m) => m.method === k)?.diff || 0), 0)} /></td>)}</tr>)}</tbody></table>
          {!laci.length && <p className="empty">{words.length ? 'No matching shifts in this period.' : 'No shifts in this period.'}</p>}</>
        : <><table><thead><tr><th>Time</th><th>Order</th><th className="hide-m">Menu</th><th className="hide-m">Cashier</th><th className="hide-m">Payment</th><th className="hide-m">Status</th><th className="r">Total</th></tr></thead>
          <tbody>{perDay(jual, 'paid_at').map(([d, rows]) => <Fragment key={d}><tr className="day"><th colSpan={6}>{dayName(d)}</th><td className="r">{rp(rows.reduce((a, o) => a + (o.status === 'paid' ? o.total : 0), 0))}</td></tr>{rows.map((o) => <tr key={o.id} className={'pick' + (o.status === 'void' ? ' void' : '')} onClick={() => setModal({ sale: o })}><td className="nw dim">{ftime(o.paid_at)}</td><td><button type="button" className="cell">{o.customer || typeName(o)}<small>{o.code}</small></button></td><td className="clip hide-m">{o.items.map((i) => `${i.qty} ${i.name}`).join(', ')}</td><td className="hide-m">{o.cashier}</td><td className="hide-m">{tr(o.method)}</td><td className="hide-m"><span className={'tag ' + saleStatus(o)[0]}>{saleStatus(o)[1]}</span></td><td className="r"><b>{rp(o.total)}</b></td></tr>)}</Fragment>)}</tbody></table>
          {!jual.length && <p className="empty">{words.length ? 'No matching transactions in this period.' : 'No transactions in this period.'}</p>}</>}
      </div>
      {modal?.kind && <Entry kind={modal.kind} onClose={() => setModal(null)} onSaved={reload} />}
      {modal?.transfer && <Transfer onClose={() => setModal(null)} onSaved={reload} />}
      {modal?.del && <Confirm title="Delete cash entry" text={`${tr(modal.del.category)} ${rp(modal.del.amount)} dihapus permanen dari catatan${modal.del.source === 'transfer' ? ', termasuk pasangannya di akun lain' : ''}.`} yes="Delete" onClose={() => setModal(null)} onYes={async () => { await api('/cash/' + modal.del.id, 'DELETE'); await reload(); }} />}
      {modal?.shift && <Modal title={'Shift: ' + modal.shift.cashier} onClose={() => setModal(null)}><div className="stack"><ShiftReceipt s={modal.shift} />
        {modal.shift.prev && <p className="muted">Shift sebelumnya ({modal.shift.prev.cashier}) ditutup dengan {rp(modal.shift.prev.counted)}. Kalau modal awalnya berbeda, cek apakah ada uang yang disetor atau diambil di antaranya.</p>}
        <button type="button" className="btn main" onClick={() => print()}>Print</button></div></Modal>}
      {modal?.sale && <Modal title={'Transaction ' + modal.sale.code} onClose={() => setModal(null)}><div className="stack"><Receipt order={modal.sale} settings={settings} />
        {modal.sale.status === 'void' && <p className="muted">{modal.sale.refund ? 'Uangnya dikembalikan' : 'Dibatalkan'} {fdate(modal.sale.voided_at)}. Alasan: {modal.sale.void_reason}</p>}
        <div className="row2">{modal.sale.status === 'paid' && modal.sale.refund !== 'menunggu' && can('refund') && <button className="btn soft" onClick={() => refund(modal.sale)}>Refund</button>}<button className="btn main" onClick={() => print()}>Reprint</button></div></div></Modal>}
    </main>
  );
}

function Entry({ kind, onClose, onSaved }) {
  const { cashCategories } = useApp();
  const [v, setV] = useState({ category: cashCategories[kind][0], account: 'Kas', amount: null, date: ymd(), note: '' });
  const [busy, act] = useAct();
  const set = (d) => setV({ ...v, ...d });
  return (
    <Modal title={kind === 'in' ? 'Record income' : 'Record expense'} onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); act(async () => { await api('/cash', 'POST', { ...v, amount: v.amount ?? 0, kind }); await onSaved(); onClose(); }, 'Entry saved'); }}>
        <Field label="Amount"><Money autoFocus required value={v.amount} onChange={(amount) => set({ amount })} /></Field>
        <Field label="Category"><select value={v.category} onChange={(e) => set({ category: e.target.value })}>{cashCategories[kind].map((c) => <option key={c} value={c}>{tr(c)}</option>)}</select></Field>
        <div className="row2"><div className="field"><span>{kind === 'in' ? 'Paid into' : 'Paid from'}</span><Seg label="Account" value={v.account} onChange={(account) => set({ account })} options={[['Kas', 'Cash'], ['Bank', 'Bank']]} /></div>
          <Field label="Date"><input type="date" required max={ymd()} value={v.date} onChange={(e) => set({ date: e.target.value })} /></Field></div>
        <Field label="Note"><input maxLength={200} value={v.note} onChange={(e) => set({ note: e.target.value })} /></Field>
        <p className="muted">{kind === 'in' ? 'Penjualan dari kasir sudah tercatat otomatis.' : 'Belanja bahan dicatat dari halaman Stock atau Purchase Order supaya stoknya ikut bertambah.'}</p>
        <button className="btn main" disabled={busy}>Save</button>
      </form>
    </Modal>
  );
}

function Transfer({ onClose, onSaved }) {
  const [v, setV] = useState({ from: 'Kas', amount: null, date: ymd(), note: '' });
  const [busy, act] = useAct();
  return (
    <Modal title="Transfer funds" onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); act(async () => { await api('/cash/transfer', 'POST', { ...v, amount: v.amount ?? 0 }); await onSaved(); onClose(); }, 'Funds transferred'); }}>
        <div className="field"><span>Direction</span><Seg label="Direction" value={v.from} onChange={(from) => setV({ ...v, from })} options={[['Kas', 'Cash to Bank'], ['Bank', 'Bank to Cash']]} /></div>
        <Field label="Amount"><Money autoFocus required value={v.amount} onChange={(amount) => setV({ ...v, amount })} /></Field>
        <Field label="Date"><input type="date" required max={ymd()} value={v.date} onChange={(e) => setV({ ...v, date: e.target.value })} /></Field>
        <p className="muted">Ini hanya catatan. Setor atau tarik uangnya tetap dilakukan sendiri.</p>
        <button className="btn main" disabled={busy}>Save</button>
      </form>
    </Modal>
  );
}
