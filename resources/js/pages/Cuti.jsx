import { useState } from 'react';
import { api, fdate, ftime, useAct, useApp, useData, ymd } from '../lib.js';
import { Field, Search, Seg, Skeleton } from '../ui.jsx';

const STATUS = { menunggu: ['over', 'Pending'], disetujui: ['good', 'Approved'], ditolak: ['fail', 'Rejected'], batal: ['ok', 'Cancelled'] };
const TYPES = { tahunan: 'Annual leave', sakit: 'Sick leave', izin: 'Personal leave' };
const Tag = ({ s }) => <span className={'tag ' + STATUS[s][0]}>{STATUS[s][1]}</span>;
const at = (s) => `${fdate(s)}, ${ftime(s)}`;
const dates = (l) => (l.date_from === l.date_to ? fdate(l.date_from) : `${fdate(l.date_from)} to ${fdate(l.date_to)}`);
const count = (n) => `${n} ${n === 1 ? 'day' : 'days'}`;

export default function Cuti() {
  const { user } = useApp();
  const [list, reload] = useData('/leaves', 15000);
  const [show, setShow] = useState('semua');
  const [q, setQ] = useState('');
  const [open, setOpen] = useState(null); // id, atau 'baru'
  if (!list) return <Skeleton />;
  if (open === 'baru') return <Request onBack={() => setOpen(null)} onSaved={async (id) => { await reload(); setOpen(id); }} />;
  if (open) return <Detail key={open} id={open} onBack={() => setOpen(null)} onChanged={reload} />;
  const admin = user.role === 'admin', wait = list.filter((l) => l.status === 'menunggu').length;
  const shown = list.filter((l) => (show === 'semua' || l.status === show) && `${l.requested_by} ${TYPES[l.type]} ${l.reason}`.toLowerCase().includes(q.trim().toLowerCase()));
  return (
    <main>
      <header className="top"><h1>Leave<em>{wait ? `${wait} pending` : ''}</em></h1><div className="acts">
        <Search label="Search name or reason" value={q} onChange={setQ} />
        <button type="button" className="btn small main" onClick={() => setOpen('baru')}>Request leave</button></div></header>
      <Seg label="Status" value={show} onChange={setShow} options={[['semua', 'All'], ['menunggu', 'Pending'], ['disetujui', 'Approved'], ['ditolak', 'Rejected']]} />
      <div className="scroll card flush"><table>
        <thead><tr><th>Name</th><th>Dates</th><th className="hide-m">Type</th><th className="hide-m">Reason</th><th>Status</th></tr></thead>
        <tbody>{shown.map((l) => <tr key={l.id} className="pick" onClick={() => setOpen(l.id)}><td><button type="button" className="cell">{l.requested_by}</button></td><td>{dates(l)}<small>{count(l.days)}</small></td><td className="hide-m">{TYPES[l.type]}</td><td className="clip hide-m">{l.reason}</td><td><Tag s={l.status} /></td></tr>)}</tbody>
      </table>{!shown.length && <p className="empty">{list.length ? 'No leave requests in this list.' : admin ? 'No leave requests yet.' : 'You have no leave requests yet.'}</p>}</div>
    </main>
  );
}

function Request({ onBack, onSaved }) {
  const { user, refresh } = useApp();
  const [v, setV] = useState({ type: 'tahunan', date_from: ymd(), date_to: ymd(), reason: '' });
  const [busy, act] = useAct();
  const admin = user.role === 'admin', set = (d) => setV({ ...v, ...d });
  const save = (e) => { e.preventDefault(); act(async () => { const l = await api('/leaves', 'POST', v); await Promise.all([onSaved(l.id), refresh()]); }, admin ? 'Leave saved' : 'Leave request sent'); };
  return (
    <main>
      <header className="top"><h1>Request leave</h1></header>
      <div className="scroll"><form className="stack po" onSubmit={save}>
        <div className="field"><span>Type</span><Seg label="Type" value={v.type} onChange={(type) => set({ type })} options={Object.entries(TYPES)} /></div>
        <div className="row2"><Field label="First day"><input type="date" required value={v.date_from} onChange={(e) => set({ date_from: e.target.value, date_to: e.target.value > v.date_to ? e.target.value : v.date_to })} /></Field>
          <Field label="Last day"><input type="date" required min={v.date_from} value={v.date_to} onChange={(e) => set({ date_to: e.target.value })} /></Field></div>
        <Field label="Reason"><input required maxLength={200} value={v.reason} onChange={(e) => set({ reason: e.target.value })} /></Field>
        <p className="muted">{admin ? 'Anda admin, jadi cuti ini langsung disetujui.' : 'Admin harus menyetujui dulu. Statusnya bisa dilihat di halaman ini.'}</p>
        <div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button className="btn main" disabled={busy}>{admin ? 'Save' : 'Send request'}</button></div>
      </form></div>
    </main>
  );
}

function Detail({ id, onBack, onChanged }) {
  const { user, refresh } = useApp();
  const [l, reload] = useData('/leaves/' + id, 15000);
  const [mode, setMode] = useState(null); // 'tolak' atau 'batal'
  const [note, setNote] = useState('');
  const [busy, act] = useAct();
  if (!l) return <Skeleton />;
  const admin = user.role === 'admin', pending = l.status === 'menunggu', mine = l.user_id === user.id;
  const send = (path, body, ok) => act(async () => { try { await api(`/leaves/${id}/${path}`, 'POST', body); } finally { await Promise.all([reload(), onChanged(), refresh()]); setMode(null); } }, ok);
  return (
    <main>
      <header className="top"><h1>{l.requested_by}</h1><Tag s={l.status} /></header>
      <div className="scroll"><div className="stack po">
        <div className="lines"><p><span>Type</span><b>{TYPES[l.type]}</b></p><p><span>Dates</span><b>{dates(l)}</b></p><p><span>Length</span><span>{count(l.days)}</span></p><p><span>Reason</span><span>{l.reason}</span></p><p><span>Requested</span><span>{at(l.requested_at)}</span></p>
          {!pending && <p><span>{STATUS[l.status][1]}</span><span>{at(l.decided_at)} by {l.decided_by}</span></p>}{l.note && <p><span>Rejection reason</span><b>{l.note}</b></p>}</div>
        {pending && !admin && <p className="muted">Menunggu persetujuan admin.</p>}
        {mode === 'tolak' ? <form className="stack" onSubmit={(e) => { e.preventDefault(); send('reject', { note }, 'Leave rejected'); }}><Field label="Rejection reason"><input required autoFocus maxLength={200} value={note} onChange={(e) => setNote(e.target.value)} /></Field><div className="row2"><button type="button" className="btn soft" onClick={() => setMode(null)}>Go back</button><button className="btn danger" disabled={busy}>Reject leave</button></div></form>
          : mode === 'batal' ? <><p>Cuti ini dibatalkan{l.status === 'disetujui' ? ' dan jadwal kerjanya berlaku lagi' : ''}.</p><div className="row2"><button type="button" autoFocus className="btn soft" onClick={() => setMode(null)}>Go back</button><button type="button" className="btn danger" disabled={busy} onClick={() => send('cancel', undefined, 'Leave cancelled')}>Cancel leave</button></div></>
          : <>{pending && admin && <div className="row2"><button type="button" className="btn soft" onClick={() => setMode('tolak')}>Reject</button><button type="button" className="btn main" disabled={busy} onClick={() => send('approve', undefined, 'Leave approved')}>Approve</button></div>}
            {((pending && mine) || (admin && l.status === 'disetujui')) && <button type="button" className="btn soft" onClick={() => setMode('batal')}>Cancel leave</button>}
            <button type="button" className="btn soft" onClick={onBack}>Back to list</button></>}
      </div></div>
    </main>
  );
}
