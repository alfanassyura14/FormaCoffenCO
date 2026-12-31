import { useState } from 'react';
import { api, fdate, ftime, nf, rp, tr, useAct, useApp, useData } from '../lib.js';
import { Field, Icon, Money, Search, Seg, Skeleton } from '../ui.jsx';

const STATUS = { dipesan: ['warn', 'Ordered'], diterima: ['ok', 'Received'], batal: ['ok', 'Cancelled'] };
const Tag = ({ s }) => <span className={'tag ' + STATUS[s][0]}>{STATUS[s][1]}</span>;
const add = (rows) => rows.reduce((a, r) => a + (r.total || 0), 0);

export default function PurchaseOrder() {
  const [list, reload] = useData('/purchases');
  const [show, setShow] = useState('semua');
  const [q, setQ] = useState('');
  const [open, setOpen] = useState(null); // id, atau 'baru'
  if (!list) return <Skeleton />;
  if (open === 'baru') return <Editor onBack={() => setOpen(null)} onSaved={async (id) => { await reload(); setOpen(id); }} />;
  if (open) return <Detail id={open} onBack={() => setOpen(null)} onChanged={reload} />;

  const wait = list.filter((p) => p.status === 'dipesan').length;
  const shown = list.filter((p) => (show === 'semua' || p.status === show) && `${p.code} ${p.supplier}`.toLowerCase().includes(q.trim().toLowerCase()));
  return (
    <main>
      <header className="top"><h1>Purchase Order<em>{wait ? `${wait} pending` : ''}</em></h1><div className="acts">
        <Search label="Search PO or supplier" value={q} onChange={setQ} />
        <button type="button" className="btn small main" onClick={() => setOpen('baru')}>Create PO</button></div></header>
      <Seg label="Status" value={show} onChange={setShow} options={[['semua', 'All'], ['dipesan', 'Ordered'], ['diterima', 'Received'], ['batal', 'Cancelled']]} />
      <div className="scroll card flush"><table>
        <thead><tr><th>Number</th><th>Supplier</th><th className="r hide-m">Ingredients</th><th className="r hide-m">Total</th><th>Status</th></tr></thead>
        <tbody>{shown.map((p) => <tr key={p.id} className="pick" onClick={() => setOpen(p.id)}><td><button type="button" className="cell">{p.code}</button><small>{fdate(p.ordered_at)}</small></td><td>{p.supplier}</td><td className="r hide-m">{p.lines_n}</td><td className="r hide-m">{rp(p.total)}</td><td><Tag s={p.status} /></td></tr>)}</tbody>
      </table>{!shown.length && <p className="empty">{list.length ? 'No purchase orders in this list.' : 'No purchase orders yet.'}</p>}</div>
    </main>
  );
}

function Editor({ po, onBack, onSaved }) {
  const { can } = useApp();
  const [ings] = useData('/ingredients');
  const [suppliers] = useData('/suppliers');
  const [supplier, setSupplier] = useState(po?.supplier_id ?? '');
  const [note, setNote] = useState(po?.note ?? '');
  const [rows, setRows] = useState(po ? po.items.map((i) => ({ ingredient_id: i.ingredient_id, qty: i.qty, total: i.total })) : [{ ingredient_id: '', qty: '', total: null }]);
  const [busy, act] = useAct();
  if (!ings || !suppliers) return <Skeleton />;
  const line = (n, d) => setRows(rows.map((r, j) => (j === n ? { ...r, ...d } : r)));
  const save = (e) => {
    e.preventDefault();
    act(async () => { const r = await api(po ? '/purchases/' + po.id : '/purchases', po ? 'PUT' : 'POST', { supplier_id: Number(supplier), note, items: rows.map((r) => ({ ingredient_id: Number(r.ingredient_id), qty: Number(r.qty), total: r.total ?? 0 })) }); await onSaved(r.id); }, 'Purchase order saved');
  };
  return (
    <main>
      <header className="top"><h1>{po ? 'Edit ' + po.code : 'New PO'}</h1></header>
      <div className="scroll"><form className="stack po" onSubmit={save}>
        <Field label="Supplier"><select required value={supplier} onChange={(e) => setSupplier(e.target.value)}><option value="" disabled>Choose a supplier</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
        {!suppliers.length && <p className="muted">No suppliers yet. {can('supplier') ? <a className="link" href="#/supplier">Add a supplier first</a> : 'Ask an admin to add one first.'}</p>}
        <div className="field"><span>Ingredients to order</span>
          {rows.map((r, n) => { const g = ings.find((i) => i.id === Number(r.ingredient_id)), low = g && g.qty <= g.min_qty; return (
            <div className="po-line" key={n}>
              <select required aria-label={`Ingredient ${n + 1}`} value={r.ingredient_id} onChange={(e) => line(n, { ingredient_id: Number(e.target.value) })}><option value="" disabled>Choose an ingredient</option>{ings.filter((i) => i.id === g?.id || !rows.some((x) => Number(x.ingredient_id) === i.id)).map((i) => <option key={i.id} value={i.id}>{i.name}</option>)}</select>
              <label className="unit"><input type="number" required min="0.001" step="any" placeholder="Quantity" aria-label={`Quantity ${n + 1}`} value={r.qty} onChange={(e) => line(n, { qty: e.target.value })} /><small>{g?.unit}</small></label>
              <Money required placeholder="Total price" aria-label={`Total price ${n + 1}`} value={r.total} onChange={(total) => line(n, { total })} />
              <button type="button" className="mini" disabled={rows.length === 1} aria-label={`Remove line ${n + 1}`} onClick={() => setRows(rows.filter((_, j) => j !== n))}><Icon name="tutup" size={16} /></button>
              {g && <small>Current stock {nf(g.qty)} {g.unit}{low ? ', needs restocking' : ''}{r.qty > 0 && r.total ? `. ${rp(r.total / r.qty)} per ${g.unit}` : ''}</small>}
            </div>); })}
          {rows.length < ings.length && <button type="button" className="btn small soft" onClick={() => setRows([...rows, { ingredient_id: '', qty: '', total: null }])}>Add ingredient</button>}</div>
        <Field label="Note"><input maxLength={200} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
        <div className="lines"><p><span>Total</span><b>{rp(add(rows))}</b></p></div>
        <p className="muted">Stok dan kas baru berubah saat barangnya diterima.</p>
        <div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button className="btn main" disabled={busy || !suppliers.length}>Save PO</button></div>
      </form></div>
    </main>
  );
}

function Detail({ id, onBack, onChanged }) {
  const { refresh } = useApp();
  const [p, reload] = useData('/purchases/' + id);
  const [mode, setMode] = useState(null); // 'ubah', 'terima', atau konfirmasi: 'batal', 'tarik'
  const [busy, act] = useAct();
  if (!p) return <Skeleton />;
  const done = async () => { await Promise.all([reload(), onChanged(), refresh()]); setMode(null); };
  if (mode === 'ubah') return <Editor po={p} onBack={() => setMode(null)} onSaved={done} />;
  if (mode === 'terima') return <Receive po={p} onBack={() => setMode(null)} onSaved={done} />;
  const got = p.status === 'diterima';
  const ask = {
    batal: ['Pesanan ini dibatalkan dan tidak bisa diterima lagi.', 'Cancel PO', () => api(`/purchases/${id}/cancel`, 'POST'), 'Purchase order cancelled'],
    tarik: ['Stok dan kas dikembalikan seperti sebelum barang diterima. PO kembali ke status Ordered.', 'Undo receipt', () => api(`/purchases/${id}/receive`, 'DELETE'), 'Receipt undone'],
  }[mode];
  return (
    <main>
      <header className="top"><h1>{p.code}</h1><Tag s={p.status} /></header>
      <div className="scroll"><div className="stack po">
        <div className="lines"><p><span>Supplier</span><b>{p.supplier}</b></p>{p.phone && <p><span>Phone number</span><span>{p.phone}</span></p>}<p><span>Ordered</span><span>{fdate(p.ordered_at)}, {ftime(p.ordered_at)} by {p.ordered_by}</span></p>
          {got && <p><span>Received</span><span>{fdate(p.received_at)}, {ftime(p.received_at)}, paid from {tr(p.account)}</span></p>}{p.note && <p><span>Note</span><span>{p.note}</span></p>}</div>
        <table><thead><tr><th>Ingredients</th><th className="r">{got ? 'Received' : 'Quantity'}</th><th className="r">Price</th></tr></thead>
          <tbody>{p.items.map((i) => <tr key={i.id}><td><b>{i.name}</b></td><td className="r">{nf(got ? i.got_qty : i.qty)} {i.unit}{got && i.got_qty !== i.qty && <small>ordered {nf(i.qty)}</small>}</td><td className="r">{rp(got ? i.got_total : i.total)}{got && i.got_total !== i.total && <small>ordered {rp(i.total)}</small>}</td></tr>)}
            <tr><td><b>Total</b></td><td /><td className="r"><b>{rp(p.total)}</b></td></tr></tbody></table>
        {ask ? <><p>{ask[0]}</p><div className="row2"><button type="button" autoFocus className="btn soft" onClick={() => setMode(null)}>Go back</button><button type="button" className="btn danger" disabled={busy} onClick={() => act(async () => { await ask[2](); await done(); }, ask[3])}>{ask[1]}</button></div></>
          : <>{p.status === 'dipesan' && <><button type="button" className="btn main big" onClick={() => setMode('terima')}>Receive goods</button>
            <div className="row2"><button type="button" className="btn soft" onClick={() => setMode('ubah')}>Edit</button><button type="button" className="btn soft" onClick={() => setMode('batal')}>Cancel PO</button></div></>}
            {got && <button type="button" className="btn soft" onClick={() => setMode('tarik')}>Undo receipt</button>}
            <button type="button" className="btn soft" onClick={onBack}>Back to list</button></>}
      </div></div>
    </main>
  );
}

function Receive({ po, onBack, onSaved }) {
  const [rows, setRows] = useState(po.items.map((i) => ({ ...i })));
  const [account, setAccount] = useState('Kas');
  const [busy, act] = useAct();
  const line = (id, d) => setRows(rows.map((r) => (r.id === id ? { ...r, ...d } : r)));
  const paid = add(rows.filter((r) => Number(r.qty) > 0));
  const save = (e) => { e.preventDefault(); act(async () => { await api(`/purchases/${po.id}/receive`, 'POST', { account, items: rows.map((r) => ({ id: r.id, qty: Number(r.qty), total: r.total ?? 0 })) }); await onSaved(); }, 'Goods received, stock updated'); };
  return (
    <main>
      <header className="top"><h1>Receive {po.code}</h1></header>
      <div className="scroll"><form className="stack po" onSubmit={save}>
        <p className="muted">Sesuaikan dengan barang dan nota dari {po.supplier}. Isi jumlah 0 kalau tidak datang.</p>
        {rows.map((r) => <div className="field" key={r.id}><span>{r.name}</span><div className="row2">
          <label className="unit"><input type="number" required min="0" step="any" aria-label={`Quantity ${r.name}`} value={r.qty} onChange={(e) => line(r.id, { qty: e.target.value })} /><small>{r.unit}</small></label>
          <Money required={Number(r.qty) > 0} disabled={!(Number(r.qty) > 0)} aria-label={`Total price ${r.name}`} value={Number(r.qty) > 0 ? r.total : 0} onChange={(total) => line(r.id, { total })} /></div></div>)}
        <div className="field"><span>Paid from</span><Seg label="Paid from" value={account} onChange={setAccount} options={[['Kas', 'Cash'], ['Bank', 'Bank']]} /></div>
        <div className="lines"><p><span>Total paid</span><b>{rp(paid)}</b></p></div>
        <div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button className="btn main" disabled={busy}>Receive and pay</button></div>
      </form></div>
    </main>
  );
}
