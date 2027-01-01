import { useState } from 'react';
import { api, fdate, ftime, nf, rp, useAct, useApp, useData } from '../lib.js';
import { Confirm, Field, Modal, Money, Search, Seg, Skeleton } from '../ui.jsx';
import Impor from './Impor.jsx';

const TYPES = { awal: 'Opening stock', beli: 'Purchase', pakai: 'Sold', batal: 'Voided sale', rusak: 'Waste', opname: 'Stock count' };
const status = (i) => (i.qty <= 0 ? ['bad', 'Out of stock'] : i.qty <= i.min_qty ? ['warn', 'Low'] : ['ok', 'OK']);
const unitCost = (n) => 'Rp' + nf(n, n < 100 ? 1 : 0);

export default function Stok() {
  const { refresh } = useApp();
  const [ings, reload] = useData('/ingredients');
  const [show, setShow] = useState('semua');
  const [q, setQ] = useState('');
  const [sel, setSel] = useState(null);
  const [modal, setModal] = useState(null);
  if (!ings) return <Skeleton />;
  const low = ings.filter((i) => i.qty <= i.min_qty);
  const shown = (show === 'semua' ? ings : low).filter((i) => i.name.toLowerCase().includes(q.trim().toLowerCase()));
  const c = ings.find((i) => i.id === sel);
  const done = async () => { await Promise.all([reload(), refresh()]); };
  if (modal?.t === 'impor') return <Impor kind="bahan" onBack={() => setModal(null)} onDone={done} />;
  return (
    <>
      <main>
        <header className="top"><h1>Stock<em>{low.length ? `${low.length} to restock` : ''}</em></h1><div className="acts">
          <Search label="Search ingredients" value={q} onChange={setQ} />
          <button type="button" className="btn small white" onClick={() => setModal({ t: 'impor' })}>Import</button>
          <button type="button" className="btn small main" onClick={() => setModal({ t: 'edit' })}>Add ingredient</button></div></header>
        <div className="between"><Seg label="Filter" value={show} onChange={setShow} options={[['semua', 'All ingredients'], ['low', 'To restock']]} /><span className="muted">Stock value <b>{rp(ings.reduce((a, i) => a + i.value, 0))}</b></span></div>
        <div className="scroll card flush"><table>
          <thead><tr><th>Ingredient</th><th>Stock</th><th className="r hide-m">Average cost</th><th className="r hide-m">Value</th><th>Status</th></tr></thead>
          <tbody>{shown.map((i) => { const [k, t] = status(i); return (
            <tr key={i.id} className="pick" onClick={() => setSel(i.id)}><td><button type="button" className="cell">{i.name}</button></td><td className="lvl"><span><b>{nf(i.qty)} {i.unit}</b><small>min {nf(i.min_qty)}</small></span><div className={k}><i style={{ width: Math.min(100, Math.max(0, i.min_qty ? (i.qty / (i.min_qty * 4)) * 100 : i.qty > 0 ? 100 : 0)) + '%' }} /></div></td><td className="r hide-m">{unitCost(i.cost)}/{i.unit}</td><td className="r hide-m">{rp(i.value)}</td><td><span className={'tag ' + k}>{t}</span></td></tr>); })}</tbody>
        </table>{!shown.length && <p className="empty">No ingredients in this list.</p>}</div>
      </main>
      {c && <Modal drawer title={c.name} onClose={() => setSel(null)}><Detail key={c.id} i={c} open={(t) => setModal({ t, i: c })} onDone={done} /></Modal>}
      {modal?.t === 'edit' && <Edit i={modal.i} onClose={() => setModal(null)} onDone={async (id) => { await done(); setSel(id); }} />}
      {['in', 'waste', 'count'].includes(modal?.t) && <Move t={modal.t} i={modal.i} onClose={() => setModal(null)} onDone={done} />}
      {modal?.t === 'del' && <Confirm title="Delete ingredient" text={`${modal.i.name} dihapus dari daftar bahan.`} yes="Delete" onClose={() => setModal(null)} onYes={async () => { await api('/ingredients/' + modal.i.id, 'DELETE'); setSel(null); await done(); }} />}
    </>
  );
}

function Detail({ i, open, onDone }) {
  const [moves, reload] = useData(`/moves?ingredient=${i.id}&v=${i.qty}_${i.value}`);
  const [undo, setUndo] = useState(null);
  return (
    <>
      <div className="facts"><div><span>Current stock</span><b>{nf(i.qty)} {i.unit}</b></div><div><span>Value</span><b>{rp(i.value)}</b></div><div><span>Used in</span><b>{i.used_in} items</b></div></div>
      <div className="hist"><h3>History</h3>{moves?.map((m) => (
        <div key={m.id}><span><b>{TYPES[m.type]}</b><small>{fdate(m.at)}, {ftime(m.at)}{m.note && m.type !== 'awal' ? `. ${m.note}` : ''}</small></span><span className="r"><b>{m.qty > 0 ? '+' : '−'}{nf(Math.abs(m.qty))}</b>{m.undoable ? <button type="button" className="link" onClick={() => setUndo(m)}>Undo</button> : null}</span></div>))}
        {moves && !moves.length && <p className="muted">No entries yet.</p>}</div>
      <div className="foot">
        <div className="row2"><button type="button" className="btn soft" onClick={() => open('count')}>Stock count</button><button type="button" className="btn soft" onClick={() => open('waste')}>Waste</button>
          <button type="button" className="btn soft" onClick={() => open('edit')}>Edit details</button><button type="button" className="btn soft" onClick={() => open('del')}>Delete</button></div>
        <button type="button" className="btn main big" onClick={() => open('in')}>Record purchase</button>
      </div>
      {undo && <Confirm title="Undo stock entry" text={`${TYPES[undo.type]} ${nf(Math.abs(undo.qty))} ${i.unit} dihapus dan stok kembali seperti sebelumnya.${undo.cash_id ? ' Pengeluaran kasnya ikut dihapus.' : ''}`} yes="Undo entry" onClose={() => setUndo(null)} onYes={async () => { await api('/moves/' + undo.id, 'DELETE'); await onDone(); reload(); }} />}
    </>
  );
}

function Edit({ i, onClose, onDone }) {
  const [v, setV] = useState(i ? { name: i.name, unit: i.unit, min_qty: i.min_qty, qty: i.qty, cost: i.cost } : { name: '', unit: 'g', min_qty: '', qty: '', cost: '' });
  const [busy, act] = useAct();
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const first = !i || i.fresh;
  return (
    <Modal title={i ? 'Edit ' + i.name : 'New ingredient'} onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); act(async () => { const r = await api(i ? '/ingredients/' + i.id : '/ingredients', i ? 'PUT' : 'POST', { name: v.name, unit: v.unit, min_qty: Number(v.min_qty), ...(first ? { qty: Number(v.qty), cost: Number(v.cost) } : {}) }); await onDone(r.id); onClose(); }, 'Ingredient saved'); }}>
        <Field label="Ingredient name"><input autoFocus required maxLength={80} value={v.name} onChange={set('name')} /></Field>
        <div className="row2"><Field label="Unit"><input required maxLength={20} list="units" value={v.unit} onChange={set('unit')} /></Field><datalist id="units">{['g', 'ml', 'pcs', 'buah', 'butir', 'lembar'].map((u) => <option key={u} value={u} />)}</datalist>
          <Field label="Minimum stock"><input type="number" min="0" step="any" value={v.min_qty} onChange={set('min_qty')} /></Field></div>
        {first ? <><div className="row2"><Field label={`Opening stock (${v.unit})`}><input type="number" min="0" step="any" value={v.qty} onChange={set('qty')} /></Field>
          <Field label={`Cost per ${v.unit || 'unit'} (Rp)`}><input type="number" min="0" step="any" value={v.cost} onChange={set('cost')} /></Field></div>
          <p className="muted">Stok awal hanya bisa diubah sebelum ada belanja atau penjualan pertama.</p></> : <p className="muted">Untuk mengubah jumlah stok, pakai Stock count atau Record purchase.</p>}
        <button className="btn main" disabled={busy}>Save ingredient</button>
      </form>
    </Modal>
  );
}

const MOVE = { in: ['Record purchase', 'Quantity bought', 'Purchase recorded'], waste: ['Record waste', 'Quantity wasted', 'Waste recorded'], count: ['Stock count', 'Actual quantity now', 'Stock adjusted'] };
function Move({ t, i, onClose, onDone }) {
  const [qty, setQty] = useState('');
  const [total, setTotal] = useState(null);
  const [account, setAccount] = useState('Kas');
  const [note, setNote] = useState('');
  const [busy, act] = useAct();
  const [title, label, ok] = MOVE[t];
  const diff = Number(qty) - i.qty;
  return (
    <Modal title={`${title}: ${i.name}`} onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); act(async () => { await api(`/ingredients/${i.id}/${t}`, 'POST', { qty: Number(qty), note, ...(t === 'in' ? { total: total ?? 0, account } : {}) }); await onDone(); onClose(); }, ok); }}>
        <p className="muted">Recorded stock {nf(i.qty)} {i.unit}</p>
        <Field label={`${label} (${i.unit})`}><input type="number" autoFocus required min={t === 'count' ? 0 : 0.001} step="any" value={qty} onChange={(e) => setQty(e.target.value)} /></Field>
        {t === 'in' && <><Field label="Total price" hint={qty > 0 && total ? `${unitCost(total / qty)} per ${i.unit}` : undefined}><Money required value={total} onChange={setTotal} /></Field>
          <div className="field"><span>Paid from</span><Seg label="Paid from" value={account} onChange={setAccount} options={[['Kas', 'Cash'], ['Bank', 'Bank']]} /></div></>}
        {t === 'count' && qty !== '' && <p>{diff ? `Selisih ${diff > 0 ? '+' : '−'}${nf(Math.abs(diff))} ${i.unit}, masuk ke laba rugi sebagai selisih stok.` : 'Sesuai dengan catatan.'}</p>}
        <Field label="Note"><input maxLength={200} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
        <button className="btn main" disabled={busy}>Save</button>
      </form>
    </Modal>
  );
}
