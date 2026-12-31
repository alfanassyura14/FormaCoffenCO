import { useState } from 'react';
import { api, useAct, useData } from '../lib.js';
import { Search, Skeleton } from '../ui.jsx';

export default function Supplier() {
  const [list, reload] = useData('/suppliers');
  const [q, setQ] = useState('');
  const [v, setV] = useState({ name: '', phone: '' });
  const [open, setOpen] = useState(null); // { t: 'ubah' | 'hapus', id, name, phone }
  const [busy, act] = useAct();
  if (!list) return <Skeleton />;
  const shown = list.filter((s) => `${s.name} ${s.phone}`.toLowerCase().includes(q.trim().toLowerCase()));
  const add = (e) => { e.preventDefault(); act(async () => { await api('/suppliers', 'POST', v); setV({ name: '', phone: '' }); await reload(); }, 'Supplier added'); };
  const rename = (e) => { e.preventDefault(); act(async () => { await api('/suppliers/' + open.id, 'PUT', { name: open.name, phone: open.phone }); setOpen(null); await reload(); }, 'Supplier saved'); };
  const remove = (s) => act(async () => { await api('/suppliers/' + s.id, 'DELETE'); setOpen(null); await reload(); }, `${s.name} deleted`);
  return (
    <main>
      <header className="top"><h1>Suppliers<em>{list.length || ''}</em></h1><div className="acts"><Search label="Search suppliers" value={q} onChange={setQ} /></div></header>
      <form className="inline sup" onSubmit={add}><input required maxLength={80} aria-label="New supplier name" placeholder="New supplier name" value={v.name} onChange={(e) => setV({ ...v, name: e.target.value })} /><input type="tel" maxLength={30} aria-label="New phone number" placeholder="Phone number" value={v.phone} onChange={(e) => setV({ ...v, phone: e.target.value })} /><button className="btn small main" disabled={busy}>Add</button></form>
      <div className="scroll card flush"><table>
        <thead><tr><th>Supplier name</th><th>Phone number</th><th><span className="sr">Actions</span></th></tr></thead>
        <tbody>{shown.map((s) => { const t = open?.id === s.id && open.t; return t === 'ubah'
          ? <tr key={s.id}><td colSpan={3}><form className="inline sup" onSubmit={rename}><input autoFocus required maxLength={80} aria-label="Supplier name" value={open.name} onChange={(e) => setOpen({ ...open, name: e.target.value })} /><input type="tel" maxLength={30} aria-label="Phone number" placeholder="Phone number" value={open.phone} onChange={(e) => setOpen({ ...open, phone: e.target.value })} /><button type="button" className="btn small soft" onClick={() => setOpen(null)}>Cancel</button><button className="btn small main" disabled={busy}>Save</button></form></td></tr>
          : t === 'hapus'
            ? <tr key={s.id}><td colSpan={3}><div className="between"><span>Hapus <b>{s.name}</b>? Riwayat purchase order-nya tetap ada.</span><div className="acts"><button type="button" autoFocus className="btn small soft" onClick={() => setOpen(null)}>Cancel</button><button type="button" className="btn small danger" disabled={busy} onClick={() => remove(s)}>Delete</button></div></div></td></tr>
            : <tr key={s.id}><td><b>{s.name}</b></td><td>{s.phone || <span className="dim">-</span>}</td><td className="r"><div className="row-acts"><button type="button" className="link" aria-label={`Edit ${s.name}`} onClick={() => setOpen({ t: 'ubah', id: s.id, name: s.name, phone: s.phone })}>Edit</button><button type="button" className="link" aria-label={`Delete ${s.name}`} onClick={() => setOpen({ t: 'hapus', id: s.id })}>Delete</button></div></td></tr>; })}</tbody>
      </table>{!shown.length && <p className="empty">{list.length ? 'No matching suppliers.' : 'No suppliers yet. Add the first one above.'}</p>}</div>
    </main>
  );
}
