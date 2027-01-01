import { useEffect, useState } from 'react';
import { api, downloadCsv, fdate, ftime, presets, rp, tr, typeName, useAct, useApp, useData } from '../lib.js';
import { Field, Range, Search, Seg, Skeleton } from '../ui.jsx';

const STATUS = { menunggu: ['over', 'Pending'], disetujui: ['good', 'Approved'], ditolak: ['fail', 'Rejected'] };
const Tag = ({ s }) => <span className={'tag ' + STATUS[s][0]}>{STATUS[s][1]}</span>;
const at = (s) => `${fdate(s)}, ${ftime(s)}`;

const day = (s) => s?.slice(0, 10) ?? '', hour = (s) => s?.slice(11, 16) ?? '';
/** Isi CSV: baris judul, lalu datanya. Angka ditulis polos supaya bisa dijumlahkan. */
const csv = (rows) => [['Requested on', 'Time', 'Order', 'Paid on', 'Type', 'Customer', 'Cashier', 'Payment', 'Amount', 'Reason', 'Order already made', 'Requested by', 'Status', 'Decided on', 'Decided by', 'Rejection reason'],
  ...rows.map((r) => [day(r.requested_at), hour(r.requested_at), r.code, day(r.paid_at), typeName(r), r.customer, r.cashier, tr(r.method), r.total, r.reason, r.restock ? 'No' : 'Yes', r.requested_by, STATUS[r.status][1], day(r.decided_at), r.decided_by, r.note])];

export default function Refund() {
  const { user, refundOrder, setRefundOrder, toast } = useApp();
  const [range, setRange] = useState(() => presets()[0].slice(1));
  const [list, reload, stale] = useData(`/refunds?from=${range[0]}&to=${range[1]}`, 10000);
  const [show, setShow] = useState('semua');
  const [q, setQ] = useState('');
  const [order, setOrder] = useState(refundOrder); // transaksi yang dibawa dari Reports
  const [open, setOpen] = useState(refundOrder ? 'baru' : null); // id, atau 'baru'
  useEffect(() => { setRefundOrder(null); }, [setRefundOrder]);
  if (!list) return <Skeleton />;
  const back = () => { setOpen(null); setOrder(null); };
  if (open === 'baru') return <Request order={order} setOrder={setOrder} onBack={back} onSaved={async (id) => { await reload(); setOrder(null); setOpen(id); }} />;
  if (open) return <Detail key={open} id={open} onBack={back} onChanged={reload} />;

  const admin = user.role === 'admin', wait = list.filter((r) => r.status === 'menunggu').length;
  const shown = list.filter((r) => (show === 'semua' || r.status === show) && `${r.code} ${r.customer} ${r.requested_by} ${r.reason}`.toLowerCase().includes(q.trim().toLowerCase()));
  // Yang menunggu dari tanggal lain tampil di layar, tetapi tidak ikut ke file periode ini.
  const inRange = shown.filter((r) => day(r.requested_at) >= range[0] && day(r.requested_at) <= range[1]);
  const download = () => { downloadCsv(`refunds_${range[0]}_${range[1]}.csv`, csv(inRange)); toast('CSV downloaded'); };
  return (
    <main>
      <header className="top"><h1>Refunds<em>{wait ? `${wait} pending` : ''}</em></h1><div className="acts">
        <Search label="Search order or reason" value={q} onChange={setQ} />
        <button type="button" className="btn small white" disabled={stale || !inRange.length} onClick={download}>Download CSV</button>
        <button type="button" className="btn small main" onClick={() => setOpen('baru')}>New refund</button></div></header>
      <div className="between"><Seg label="Status" value={show} onChange={setShow} options={[['semua', 'All'], ['menunggu', 'Pending'], ['disetujui', 'Approved'], ['ditolak', 'Rejected']]} /><Range value={range} onChange={setRange} /></div>
      <div className="scroll card flush"><table>
        <thead><tr><th>Order</th><th className="hide-m">Reason</th><th className="hide-m">Requested by</th><th className="r">Amount</th><th>Status</th></tr></thead>
        <tbody>{shown.map((r) => <tr key={r.id} className="pick" onClick={() => setOpen(r.id)}><td><button type="button" className="cell">{r.code}</button><small>{r.customer || typeName(r)}</small></td><td className="clip hide-m">{r.reason}</td><td className="hide-m">{r.requested_by}<small>{at(r.requested_at)}</small></td><td className="r"><b>{rp(r.total)}</b></td><td><Tag s={r.status} /></td></tr>)}</tbody>
      </table>{!shown.length && <p className="empty">{list.length ? 'No refunds in this list.' : admin ? 'No refund requests in this period.' : 'You have no refund requests in this period.'}</p>}</div>
    </main>
  );
}

const Sale = ({ o }) => <>
  <div className="lines"><p><span>Order</span><b>{o.code}</b></p><p><span>Paid</span><span>{at(o.paid_at)}</span></p>{o.customer && <p><span>Customer</span><span>{o.customer}</span></p>}<p><span>Cashier</span><span>{o.cashier}</span></p><p><span>Payment</span><span>{tr(o.method)}</span></p></div>
  <table><thead><tr><th>Menu</th><th className="r">Quantity</th><th className="r">Price</th></tr></thead>
    <tbody>{o.items.map((i) => <tr key={i.id}><td><b>{i.name}</b>{i.options.length > 0 && <small>{i.options.map((x) => x.name).join(', ')}</small>}</td><td className="r">{i.qty}</td><td className="r">{rp(i.qty * i.price)}</td></tr>)}
      <tr><td><b>Refund total</b><small>termasuk pajak dan diskon</small></td><td /><td className="r"><b>{rp(o.total)}</b></td></tr></tbody></table>
</>;

function Request({ order, setOrder, onBack, onSaved }) {
  const { user, refresh } = useApp();
  const [busy, act] = useAct();
  const [reason, setReason] = useState('');
  const [made, setMade] = useState(null);
  if (!order) return <Find onPick={setOrder} onBack={onBack} />;
  const admin = user.role === 'admin', done = made ?? order.items.some((i) => i.done_at);
  const save = (e) => { e.preventDefault(); act(async () => { const r = await api('/refunds', 'POST', { order_id: order.id, reason, restock: !done }); await Promise.all([onSaved(r.id), refresh()]); }, admin ? 'Transaction refunded' : 'Refund request sent'); };
  return (
    <main>
      <header className="top"><h1>New refund</h1></header>
      <div className="scroll"><form className="stack po" onSubmit={save}>
        <Sale o={order} />
        <Field label="Reason"><input required autoFocus maxLength={200} value={reason} onChange={(e) => setReason(e.target.value)} /></Field>
        <div className="field"><span>Order condition</span><Seg label="Order condition" value={done} onChange={setMade} options={[[false, 'Not made yet'], [true, 'Already made']]} />
          <small>{done ? 'Bahannya sudah terpakai, jadi stok tidak dikembalikan.' : 'Stok bahannya dikembalikan.'}</small></div>
        <p className="muted">{admin ? 'Anda admin, jadi refund ini langsung disetujui dan dicatat sebagai uang keluar.' : 'Admin harus menyetujui dulu. Jangan kembalikan uang ke tamu sebelum statusnya Approved.'}</p>
        <div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button className="btn main" disabled={busy}>{admin ? 'Refund now' : 'Send request'}</button></div>
      </form></div>
    </main>
  );
}

function Find({ onPick, onBack }) {
  const { toast } = useApp();
  const [q, setQ] = useState('');
  const [found, setFound] = useState(null);
  const word = q.trim();
  useEffect(() => {
    setFound(null);
    if (word.length < 3) return;
    let live = true;
    const t = setTimeout(() => api('/refunds/orders?q=' + encodeURIComponent(word)).then((r) => live && setFound(r), (e) => live && toast(e.message, true)), 250);
    return () => { live = false; clearTimeout(t); };
  }, [word, toast]);
  return (
    <main>
      <header className="top"><h1>New refund</h1></header>
      <div className="scroll"><div className="stack po">
        <Search autoFocus label="Order number or customer name" value={q} onChange={setQ} />
        <p className="muted">Ketik minimal 3 huruf atau angka. Nomor pesanan ada di struk, misalnya 001.</p>
        {found?.length > 0 && <table><tbody>{found.map((o) => <tr key={o.id} className="pick" onClick={() => onPick(o)}><td><button type="button" className="cell">{o.code}</button><small>{at(o.paid_at)}</small></td><td>{o.customer || typeName(o)}<small>{o.items.map((i) => `${i.qty} ${i.name}`).join(', ')}</small></td><td className="r"><b>{rp(o.total)}</b></td></tr>)}</tbody></table>}
        {found?.length === 0 && <p className="empty">No refundable transactions found.</p>}
        <button type="button" className="btn soft" onClick={onBack}>Back</button>
      </div></div>
    </main>
  );
}

function Detail({ id, onBack, onChanged }) {
  const { user, refresh } = useApp();
  const [r, reload] = useData('/refunds/' + id, 10000);
  const [mode, setMode] = useState(null); // 'setuju' atau 'tolak'
  const [note, setNote] = useState('');
  const [busy, act] = useAct();
  if (!r) return <Skeleton />;
  const pending = r.status === 'menunggu', cash = r.method === 'Tunai';
  const send = (path, body, ok) => act(async () => { try { await api(`/refunds/${id}/${path}`, 'POST', body); } finally { await Promise.all([reload(), onChanged(), refresh()]); setMode(null); } }, ok);
  return (
    <main>
      <header className="top"><h1>Refund {r.code}</h1><Tag s={r.status} /></header>
      <div className="scroll"><div className="stack po">
        <div className="lines"><p><span>Reason</span><b>{r.reason}</b></p><p><span>Order condition</span><span>{r.restock ? 'Not made yet, stock returned' : 'Already made, stock not returned'}</span></p><p><span>Requested</span><span>{at(r.requested_at)} by {r.requested_by}</span></p>
          {!pending && <p><span>{STATUS[r.status][1]}</span><span>{at(r.decided_at)} by {r.decided_by}</span></p>}{r.note && <p><span>Rejection reason</span><b>{r.note}</b></p>}</div>
        <Sale o={r.order} />
        {pending && user.role !== 'admin' && <p className="muted">Menunggu persetujuan admin. Jangan kembalikan uang ke tamu dulu.</p>}
        {r.status === 'disetujui' && <p className="muted">{cash ? `Kembalikan ${rp(r.total)} tunai dari laci ke tamu.` : `Kembalikan ${rp(r.total)} ke tamu lewat ${tr(r.method)}. Aplikasi hanya mencatat, uangnya dikirim sendiri.`}</p>}
        {pending && user.role === 'admin' && (mode === 'tolak'
          ? <form className="stack" onSubmit={(e) => { e.preventDefault(); send('reject', { note }, 'Refund rejected'); }}><Field label="Rejection reason"><input required autoFocus maxLength={200} value={note} onChange={(e) => setNote(e.target.value)} /></Field><div className="row2"><button type="button" className="btn soft" onClick={() => setMode(null)}>Go back</button><button className="btn danger" disabled={busy}>Reject refund</button></div></form>
          : mode === 'setuju'
          ? <><p>{rp(r.total)} dicatat keluar dari {cash ? 'laci kas' : 'bank'}{r.restock ? ' dan stok bahannya dikembalikan' : ''}. Ini tidak bisa dibatalkan.</p><div className="row2"><button type="button" autoFocus className="btn soft" onClick={() => setMode(null)}>Go back</button><button type="button" className="btn main" disabled={busy} onClick={() => send('approve', undefined, 'Refund approved')}>Yes, approve</button></div></>
          : <div className="row2"><button type="button" className="btn soft" onClick={() => setMode('tolak')}>Reject</button><button type="button" className="btn main" onClick={() => setMode('setuju')}>Approve</button></div>)}
        {!mode && <button type="button" className="btn soft" onClick={onBack}>Back to list</button>}
      </div></div>
    </main>
  );
}
