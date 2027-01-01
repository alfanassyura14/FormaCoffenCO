import { useEffect, useRef, useState } from 'react';
import { api, fdate, ftime, presets, useAct, useApp, useData } from '../lib.js';
import { Range, Seg, Skeleton } from '../ui.jsx';
import { locate } from '../face.js';
import FaceScan from '../FaceScan.jsx';
import { ROLES } from '../nav.js';

const STATUS = { tepat: ['good', 'On time'], telat: ['over', 'Late'], lupa: ['fail', 'No clock out'], absen: ['fail', 'Absent'], belum: ['over', 'Not in yet'], nanti: ['live', 'Upcoming'], cuti: ['live', 'On leave'] };
const Tag = ({ r }) => { const s = r.status === 'tepat' && !r.start ? ['good', 'Present'] : STATUS[r.status]; return <span className={'tag ' + s[0]}>{s[1]}{r.late > 0 && r.status === 'telat' ? ` ${r.late >= 60 ? Math.floor(r.late / 60) + 'h ' : ''}${r.late % 60}m` : ''}</span>; };
const hours = (r) => (r?.start ? `${r.start} – ${r.end}` : '-');
const time = (s) => (s ? ftime(s) : '-');

export default function Absen() {
  const { user } = useApp();
  const [tab, setTab] = useState('saya');
  const [scan, setScan] = useState(null); // { kind } untuk absen, { person } untuk mendaftarkan wajah
  if (scan?.kind) return <Clock kind={scan.kind} onBack={() => setScan(null)} />;
  if (scan?.person) return <Enroll person={scan.person} onBack={() => setScan(null)} />;
  return (
    <main>
      <header className="top"><h1>Attendance</h1>{user.role === 'admin' && <Seg label="View" value={tab} onChange={setTab} options={[['saya', 'Mine'], ['tim', 'Team'], ['wajah', 'Faces']]} />}</header>
      {tab === 'saya' ? <Mine onClock={(kind) => setScan({ kind })} /> : tab === 'tim' ? <Team /> : <Faces onEnroll={(person) => setScan({ person })} />}
    </main>
  );
}

function Mine({ onClock }) {
  const { user } = useApp();
  const [d] = useData('/attendance/me');
  if (!d) return <Skeleton />;
  const now = d.open ?? d.today, kind = d.open ? 'out' : d.today ? null : 'in', admin = user.role === 'admin';
  const block = !d.face ? `Wajah Anda belum didaftarkan. ${admin ? 'Daftarkan dulu di tab Faces.' : 'Minta admin mendaftarkannya.'}` : !d.place ? `Lokasi kafe belum diatur. ${admin ? 'Isi dulu di Settings.' : 'Minta admin mengisinya di Settings.'}` : '';
  return <>
    <section className="kpis" aria-label="Today">
      <div className="dark"><span>{d.leave ? 'On leave today' : 'Your schedule today'}</span><b>{d.schedule?.off ? 'Libur' : d.schedule ? hours(d.schedule) : d.leave ? 'Leave' : 'Not scheduled'}</b><small>{fdate(new Date().toLocaleDateString('sv'), { weekday: 'long', day: 'numeric', month: 'long' })}{d.schedule?.note ? `, ${d.schedule.note}` : ''}</small></div>
      <div><span>Clock in</span><b>{time(now?.in_at)}</b></div><div><span>Clock out</span><b>{time(now?.out_at)}</b></div>
    </section>
    {block ? <p className="note">{block}</p> : kind ? <button type="button" className="btn main big" onClick={() => onClock(kind)}>{kind === 'in' ? 'Clock in' : 'Clock out'}</button> : <p className="note">Absen hari ini sudah lengkap.</p>}
    <div className="scroll card flush"><table>
      <thead><tr><th>Date</th><th className="hide-m">Schedule</th><th>Clock in</th><th>Clock out</th><th>Status</th></tr></thead>
      <tbody>{d.recent.map((r) => <tr key={r.id}><td className="nw"><b>{fdate(r.date, { weekday: 'short', day: 'numeric', month: 'short' })}</b></td><td className="hide-m nw">{hours(r)}</td><td>{time(r.in_at)}</td><td>{time(r.out_at)}</td><td><Tag r={r} /></td></tr>)}</tbody>
    </table>{!d.recent.length && <p className="empty">No attendance yet.</p>}</div>
  </>;
}

function Clock({ kind, onBack }) {
  const [place, setPlace] = useState(null); // { ok } atau { error }
  const [sent, setSent] = useState(null);
  const [again, setAgain] = useState(0);
  const spot = useRef();
  useEffect(() => { setPlace(null); spot.current = locate(); spot.current.then((p) => setPlace({ ok: p }), (e) => setPlace({ error: e.message })); }, [again]);
  const done = async (scan) => {
    setSent({ busy: true });
    try { setSent({ row: await api('/attendance', 'POST', { kind, ...scan, ...(await spot.current) }) }); } catch (e) { setSent({ error: e.message }); }
  };
  const title = kind === 'in' ? 'Clock in' : 'Clock out', fail = sent?.error ?? place?.error;
  return (
    <main>
      <header className="top"><h1>{title}</h1><button type="button" className="btn small white" onClick={onBack}>Back</button></header>
      <div className="scroll"><div className="stack">
        {sent?.row ? <div className="scan-done"><span className="tag good">{kind === 'in' ? 'Clocked in' : 'Clocked out'}</span><b>{ftime(sent.row[kind + '_at'])}</b><p className="muted">{sent.row.name}, {sent.row[kind + '_distance']} m dari kafe.{kind === 'in' && sent.row.late > 0 ? ` Terlambat ${sent.row.late} menit.` : ''}</p><button type="button" autoFocus className="btn main" onClick={onBack}>Done</button></div>
          : fail ? <><p className="err" role="alert">{fail}</p><div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button type="button" className="btn main" onClick={() => { setSent(null); setAgain(again + 1); }}>Try again</button></div></>
          : <><FaceScan key={again} onDone={done} /><p className="muted" role="status">{sent?.busy ? (place ? 'Mencocokkan wajah dan lokasi…' : 'Wajah terbaca. Menunggu GPS…') : place?.ok ? `Lokasi ditemukan, ketelitian ${Math.round(place.ok.accuracy)} m.` : 'Mencari lokasi…'}</p></>}
      </div></div>
    </main>
  );
}

function Team() {
  const [range, setRange] = useState(() => presets()[0].slice(1));
  const [rows] = useData(`/attendance?from=${range[0]}&to=${range[1]}`, 30000);
  const [photo, setPhoto] = useState(null); // baris yang fotonya dibuka
  if (!rows) return <Skeleton />;
  const n = (...s) => rows.filter((r) => s.includes(r.status)).length;
  return <>
    <section className="kpis" aria-label="Summary"><div className="dark"><span>Present</span><b>{rows.filter((r) => r.in_at).length}</b></div><div><span>Late</span><b>{n('telat')}</b></div><div><span>Not in</span><b>{n('absen', 'belum')}</b></div></section>
    <Range value={range} onChange={setRange} />
    <div className="scroll card flush"><table>
      <thead><tr><th>Name</th><th className="hide-m">Schedule</th><th>Clock in</th><th>Clock out</th><th>Status</th><th className="hide-m"><span className="sr">Photos</span></th></tr></thead>
      <tbody>{rows.map((r) => { const k = r.user_id + r.date, open = photo === k; return [
        <tr key={k}><td><b>{r.name}</b><small>{fdate(r.date, { weekday: 'short', day: 'numeric', month: 'short' })}</small></td><td className="hide-m nw">{hours(r)}</td>
          {['in', 'out'].map((d) => <td key={d}>{time(r[d + '_at'])}{r[d + '_distance'] != null && <small>{r[d + '_distance']} m away</small>}</td>)}<td><Tag r={r} /></td>
          <td className="r hide-m">{r.photos && <button type="button" className="link" aria-expanded={open} onClick={() => setPhoto(open ? null : k)}>{open ? 'Hide' : 'Photos'}</button>}</td></tr>,
        open && <tr key={k + 'f'}><td colSpan={6}><div className="shots">{['in', 'out'].filter((d) => r.photos.split(',').includes(d)).map((d) => <figure key={d}><img src={`/api/attendance/${r.id}/${d}`} alt={`${r.name}, clock ${d}`} /><figcaption>Clock {d} {time(r[d + '_at'])}</figcaption></figure>)}</div></td></tr>]; })}</tbody>
    </table>{!rows.length && <p className="empty">No schedule or attendance in this period.</p>}</div>
  </>;
}

function Faces({ onEnroll }) {
  const [list, reload] = useData('/faces');
  const [del, setDel] = useState(null);
  const [busy, act] = useAct();
  if (!list) return <Skeleton />;
  return <>
    <p className="muted">Yang disimpan adalah ciri wajah berupa angka, bukan fotonya. Foto saat absen terhapus sendiri setelah 90 hari.</p>
    <div className="scroll card flush"><table>
      <thead><tr><th>Name</th><th>Face</th><th><span className="sr">Actions</span></th></tr></thead>
      <tbody>{list.map((p) => del === p.id
        ? <tr key={p.id}><td colSpan={3}><div className="between"><span>Hapus data wajah <b>{p.name}</b>? Karyawan ini tidak bisa absen sampai didaftarkan lagi.</span><div className="acts"><button type="button" autoFocus className="btn small soft" onClick={() => setDel(null)}>Cancel</button><button type="button" className="btn small danger" disabled={busy} onClick={() => act(async () => { await api('/faces/' + p.id, 'DELETE'); setDel(null); await reload(); }, 'Face data deleted')}>Delete</button></div></div></td></tr>
        : <tr key={p.id}><td><b>{p.name}</b><small>{ROLES[p.role]}</small></td><td><span className={'tag ' + (p.at ? 'good' : 'over')}>{p.at ? 'Registered' : 'Not registered'}</span>{p.at && <small>{fdate(p.at)} by {p.by}</small>}</td>
          <td className="r"><div className="row-acts"><button type="button" className="link" aria-label={`${p.at ? 'Redo' : 'Register'} ${p.name}`} onClick={() => onEnroll(p)}>{p.at ? 'Redo' : 'Register'}</button>{p.at && <button type="button" className="link" aria-label={`Delete face of ${p.name}`} onClick={() => setDel(p.id)}>Delete</button>}</div></td></tr>)}</tbody>
    </table></div>
  </>;
}

function Enroll({ person, onBack }) {
  const { toast } = useApp();
  const [ok, setOk] = useState(false);
  const [start, setStart] = useState(false);
  const [error, setError] = useState('');
  const done = async ({ faces }) => { try { await api('/faces/' + person.id, 'POST', { faces }); toast(`${person.name}'s face registered`); onBack(); } catch (e) { setError(e.message); setStart(false); } };
  return (
    <main>
      <header className="top"><h1>Register face</h1><button type="button" className="btn small white" onClick={onBack}>Back</button></header>
      <div className="scroll"><div className="stack">
        {start ? <FaceScan onDone={done} /> : <div className="stack narrow">
          <p><b>{person.name}</b> harus berdiri di depan kamera, sendirian dan di tempat yang terang. Lepas masker dan kacamata hitam.</p>
          {error && <p className="err" role="alert">{error}</p>}
          <label className="check"><input type="checkbox" checked={ok} onChange={(e) => setOk(e.target.checked)} />Karyawan ini setuju ciri wajahnya disimpan untuk absen.</label>
          <button type="button" className="btn main" disabled={!ok} onClick={() => { setError(''); setStart(true); }}>Open camera</button></div>}
      </div></div>
    </main>
  );
}
