import { useRef, useState } from 'react';
import { api, fdate, ftime, useAct, useApp, useData, ymd } from '../lib.js';
import { Field, Icon, Search, Seg, Skeleton } from '../ui.jsx';

const STATUS = { menunggu: ['over', 'Pending'], disetujui: ['good', 'Approved'], ditolak: ['fail', 'Rejected'], batal: ['ok', 'Cancelled'] };
const TYPES = { tahunan: 'Annual leave', sakit: 'Sick leave', izin: 'Personal leave' };
const Tag = ({ s }) => <span className={'tag ' + STATUS[s][0]}>{STATUS[s][1]}</span>;
const at = (s) => `${fdate(s)}, ${ftime(s)}`;
const dates = (l) => (l.date_from === l.date_to ? fdate(l.date_from) : `${fdate(l.date_from)} to ${fdate(l.date_to)}`);
const count = (n) => `${n} ${n === 1 ? 'day' : 'days'}`;

const MAX_FILES = 3, MAX_BYTES = 5 * 1024 * 1024;
const size = (n) => (n >= 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
const asUrl = (blob) => new Promise((ok, no) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = () => no(new Error('This file could not be read')); r.readAsDataURL(blob); });

/** Foto dikecilkan di perangkat supaya cepat terkirim, tapi tulisan di surat tetap terbaca. PDF dikirim apa adanya. */
async function prepare(file) {
  let blob = file, type = file.type;
  if (type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) {
    const img = await createImageBitmap(file).catch(() => { throw new Error('Only photos and PDF files can be attached'); });
    const k = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(img.width * k)); c.height = Math.max(1, Math.round(img.height * k));
    const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height); img.close();
    blob = await new Promise((ok, no) => c.toBlob((b) => (b ? ok(b) : no(new Error('The photo could not be processed'))), 'image/jpeg', 0.85));
    type = 'image/jpeg';
  } else type = 'application/pdf';
  return { name: file.name, type, size: blob.size, data: await asUrl(blob) };
}

/** Satu lampiran: gambar kecil untuk foto, kotak PDF untuk dokumen. */
const Thumb = ({ f, src }) => <><span className="thumb">{f.type === 'application/pdf' ? 'PDF' : <img alt="" src={src} />}</span><span className="grow"><b>{f.name}</b><small>{size(f.size)}</small></span></>;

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
        <tbody>{shown.map((l) => <tr key={l.id} className="pick" onClick={() => setOpen(l.id)}><td><button type="button" className="cell">{l.requested_by}</button></td><td>{dates(l)}<small>{count(l.days)}</small></td><td className="hide-m">{TYPES[l.type]}</td><td className="clip hide-m">{l.reason}{l.files > 0 && <small>{l.files} {l.files === 1 ? 'attachment' : 'attachments'}</small>}</td><td><Tag s={l.status} /></td></tr>)}</tbody>
      </table>{!shown.length && <p className="empty">{list.length ? 'No leave requests in this list.' : admin ? 'No leave requests yet.' : 'You have no leave requests yet.'}</p>}</div>
    </main>
  );
}

function Request({ onBack, onSaved }) {
  const { user, refresh } = useApp();
  const [v, setV] = useState({ type: 'tahunan', date_from: ymd(), date_to: ymd(), reason: '', files: [] });
  const [busy, act] = useAct();
  const [reading, add] = useAct();
  const key = useRef(0);
  const admin = user.role === 'admin', set = (d) => setV({ ...v, ...d });
  const attach = (picked) => add(async () => {
    if (v.files.length + picked.length > MAX_FILES) throw new Error(`Attach at most ${MAX_FILES} files`);
    const more = [];
    for (const f of picked) more.push({ ...(await prepare(f)), key: ++key.current });
    if ([...v.files, ...more].reduce((n, f) => n + f.size, 0) > MAX_BYTES) throw new Error('The attachments are larger than 5 MB in total');
    setV((v) => ({ ...v, files: [...v.files, ...more] }));
  });
  const save = (e) => { e.preventDefault(); act(async () => { const l = await api('/leaves', 'POST', { ...v, files: v.files.map(({ name, data }) => ({ name, data })) }); await Promise.all([onSaved(l.id), refresh()]); }, admin ? 'Leave saved' : 'Leave request sent'); };
  return (
    <main>
      <header className="top"><h1>Request leave</h1></header>
      <div className="scroll"><form className="stack po" onSubmit={save}>
        <div className="field"><span>Type</span><Seg label="Type" value={v.type} onChange={(type) => set({ type })} options={Object.entries(TYPES)} /></div>
        <div className="row2"><Field label="First day"><input type="date" required value={v.date_from} onChange={(e) => set({ date_from: e.target.value, date_to: e.target.value > v.date_to ? e.target.value : v.date_to })} /></Field>
          <Field label="Last day"><input type="date" required min={v.date_from} value={v.date_to} onChange={(e) => set({ date_to: e.target.value })} /></Field></div>
        <Field label="Reason"><input required maxLength={200} value={v.reason} onChange={(e) => set({ reason: e.target.value })} /></Field>
        <div className="field"><span>Attachments (optional)</span>
          {v.files.length > 0 && <div className="files">{v.files.map((f) => <div key={f.key}><Thumb f={f} src={f.data} /><button type="button" className="mini" aria-label={`Remove ${f.name}`} disabled={busy} onClick={() => setV((v) => ({ ...v, files: v.files.filter((x) => x.key !== f.key) }))}><Icon name="tutup" size={16} /></button></div>)}</div>}
          {v.files.length < MAX_FILES && <label className="btn soft file" aria-disabled={reading || busy}>{reading ? 'Reading file…' : 'Add photo or file'}<input type="file" multiple accept="image/*,application/pdf" className="sr" disabled={reading || busy} onChange={(e) => { const picked = [...e.target.files]; e.target.value = ''; if (picked.length) attach(picked); }} /></label>}
          <small>Misalnya surat dokter. Foto atau PDF, paling banyak {MAX_FILES} file dengan total 5 MB.</small></div>
        <p className="muted">{admin ? 'Anda admin, jadi cuti ini langsung disetujui.' : 'Admin harus menyetujui dulu. Statusnya bisa dilihat di halaman ini.'}</p>
        <div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button className="btn main" disabled={busy || reading}>{admin ? 'Save' : 'Send request'}</button></div>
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
        {l.files.length > 0 && <div className="field"><span>Attachments</span><div className="files">{l.files.map((f) => { const url = `/api/leaves/${id}/files/${f.id}`; return <a key={f.id} href={url} target="_blank" rel="noreferrer"><Thumb f={f} src={url} /></a>; })}</div></div>}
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
