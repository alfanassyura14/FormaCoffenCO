import { useRef, useState } from 'react';
import { api, fdate, parse, useAct, useApp, useData, ymd } from '../lib.js';
import { Icon, Skeleton } from '../ui.jsx';

const plus = (d, n) => { const x = parse(d); x.setDate(x.getDate() + n); return ymd(x); };
const monday = (d) => plus(d, -((parse(d).getDay() + 6) % 7));

export default function Jadwal() {
  const { user, toast } = useApp();
  const [week, setWeek] = useState(() => monday(ymd()));
  const [data, reload, stale] = useData('/schedules?date=' + week);
  const [setup, setSetup] = useState(false);
  const [pick, setPick] = useState(null); // id shift, 'libur', atau 'kosong'
  const [draft, setDraft] = useState({}); // sel yang baru diketuk, tampil sebelum server menjawab
  const [busy, act] = useAct();
  const queue = useRef(Promise.resolve()), left = useRef(0);
  if (!data || (stale && data.from !== week)) return <Skeleton />;
  if (setup) return <Shifts list={data.shifts} onBack={() => setSetup(false)} onSaved={async () => { await reload(); setSetup(false); }} />;

  const admin = user.role === 'admin', days = Array.from({ length: 7 }, (_, i) => plus(week, i)), today = ymd();
  const brush = pick === 'libur' || pick === 'kosong' ? pick : (data.shifts.find((s) => s.id === pick) ?? data.shifts[0])?.id ?? 'libur';
  const key = (p, d) => p.id + d;
  const at = (p, d) => (key(p, d) in draft ? draft[key(p, d)] : data.rows.find((r) => r.user_id === p.id && r.date === d));
  const away = (p, d) => data.leaves.some((l) => l.user_id === p.id && d >= l.date_from && d <= l.date_to);
  // Ketukan cepat dikirim berurutan; data dimuat ulang sekali setelah semuanya tersimpan.
  const paint = (p, d) => {
    const s = data.shifts.find((x) => x.id === brush), off = brush === 'libur';
    setDraft((o) => ({ ...o, [key(p, d)]: off ? { off: 1 } : s && { start: s.start, end: s.end, note: s.name } }));
    left.current++;
    queue.current = queue.current.then(() => api('/schedules', 'PUT', { user_id: p.id, dates: [d], off, shift_id: s?.id ?? null })).catch((e) => toast(e.message, true)).then(async () => { if (--left.current === 0) { await reload(); if (left.current === 0) setDraft({}); } });
  };
  const cell = (p, d) => { const r = at(p, d); return away(p, d) ? <span className="tag live">Leave</span> : r?.off ? 'Libur' : r ? <span className="slot-t"><b>{r.note || r.start}</b>{r.note ? `${r.start}–${r.end}` : r.end}</span> : <span className="dim">{admin ? '+' : '-'}</span>; };
  return (
    <main>
      <header className="top"><h1>Schedule</h1><div className="acts">
        <button type="button" className="btn small white" onClick={() => setWeek(plus(week, -7))}>Previous</button>
        <button type="button" className="btn small white" disabled={week === monday(today)} onClick={() => setWeek(monday(today))}>This week</button>
        <button type="button" className="btn small white" onClick={() => setWeek(plus(week, 7))}>Next</button></div></header>
      <div className="between"><b>{fdate(days[0], { day: 'numeric', month: 'long' })} to {fdate(days[6], { day: 'numeric', month: 'long', year: 'numeric' })}</b>
        {admin ? <div className="row-acts"><button type="button" className="link" onClick={() => setSetup(true)}>Shift hours</button><button type="button" className="link" disabled={busy} onClick={() => act(async () => { const { n } = await api('/schedules/copy', 'POST', { date: week }); await reload(); if (!n) throw new Error('Nothing to copy from last week'); }, 'Last week copied')}>Copy last week</button></div> : <span className="muted">Hanya admin yang bisa mengubah jadwal.</span>}</div>
      {admin && (data.shifts.length ? <div className="paint" role="group" aria-label="Shift to fill in">
        {data.shifts.map((s) => <button type="button" key={s.id} aria-pressed={brush === s.id} onClick={() => setPick(s.id)}>{s.name}<small>{s.start}–{s.end}</small></button>)}
        <button type="button" className="off" aria-pressed={brush === 'libur'} onClick={() => setPick('libur')}>Libur</button>
        <button type="button" aria-pressed={brush === 'kosong'} onClick={() => setPick('kosong')}>Clear</button>
        <span className="muted">Pilih, lalu ketuk harinya.</span></div>
        : <div className="note between"><span>Belum ada shift. Atur dulu jam kerja tiap shift.</span><button type="button" className="btn small main" onClick={() => setSetup(true)}>Add shifts</button></div>)}
      <div className="scroll card flush"><table className="week">
        <thead><tr><th>Name</th>{days.map((d) => <th key={d} aria-current={d === today ? 'date' : undefined}>{fdate(d, { weekday: 'short' })}<small>{fdate(d)}</small></th>)}</tr></thead>
        <tbody>{data.people.map((p) => <tr key={p.id}><td><b>{p.name}</b></td>{days.map((d) => { const cls = !away(p, d) && at(p, d)?.off ? 'off' : undefined; return <td key={d} aria-current={d === today ? 'date' : undefined}>{admin && data.shifts.length > 0 && !away(p, d) ? <button type="button" className={cls} aria-label={`${p.name}, ${fdate(d, { weekday: 'long', day: 'numeric', month: 'long' })}`} onClick={() => paint(p, d)}>{cell(p, d)}</button> : <div className={cls}>{cell(p, d)}</div>}</td>; })}</tr>)}</tbody>
      </table></div>
    </main>
  );
}

/** Daftar jam kerja: Shift 1 jam berapa sampai jam berapa, dan seterusnya. */
function Shifts({ list, onBack, onSaved }) {
  const blank = (n) => ({ name: `Shift ${n}`, start: '', end: '' });
  const [rows, setRows] = useState(list.length ? list : [blank(1)]);
  const [busy, act] = useAct();
  const line = (n, d) => setRows(rows.map((r, j) => (j === n ? { ...r, ...d } : r)));
  const save = (e) => { e.preventDefault(); act(async () => { await api('/schedules/shifts', 'PUT', { shifts: rows }); await onSaved(); }, 'Shift hours saved'); };
  const next = () => { let n = rows.length + 1; while (rows.some((r) => r.name === `Shift ${n}`)) n++; return blank(n); };
  return (
    <main>
      <header className="top"><h1>Shift hours</h1></header>
      <div className="scroll"><form className="stack po" onSubmit={save}>
        <div className="shift-line muted" aria-hidden="true"><span>Name</span><span>Start</span><span>End</span></div>
        {rows.map((r, n) => <div className="shift-line" key={r.id ?? 'baru' + n}>
          <input required maxLength={20} aria-label={`Name ${n + 1}`} value={r.name} onChange={(e) => line(n, { name: e.target.value })} />
          <input type="time" required aria-label={`Start ${n + 1}`} value={r.start} onChange={(e) => line(n, { start: e.target.value })} />
          <input type="time" required aria-label={`End ${n + 1}`} value={r.end} onChange={(e) => line(n, { end: e.target.value })} />
          <button type="button" className="mini" aria-label={`Remove ${r.name}`} onClick={() => setRows(rows.filter((_, j) => j !== n))}><Icon name="tutup" size={16} /></button></div>)}
        {rows.length < 12 && <button type="button" className="btn small soft" onClick={() => setRows([...rows, next()])}>Add shift</button>}
        <p className="muted">Jam yang diubah berlaku untuk jadwal hari ini dan seterusnya. Jadwal yang sudah lewat tidak berubah.</p>
        <div className="row2"><button type="button" className="btn soft" onClick={onBack}>Back</button><button className="btn main" disabled={busy}>Save</button></div>
      </form></div>
    </main>
  );
}
