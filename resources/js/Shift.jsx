import { useState } from 'react';
import { api, fdate, ftime, nf, rp, tr, useAct, useApp, useData } from './lib.js';
import { Field, Modal, Money, Seg, Skeleton } from './ui.jsx';

const NOTES = [100000, 50000, 20000, 10000, 5000, 2000, 1000];

/** Hitung uang laci per pecahan, atau tulis totalnya langsung. value null = belum diisi. */
function CountCash({ label, value, onChange }) {
  const [mode, setMode] = useState('pecahan');
  const [n, setN] = useState({});
  const set = (k, v) => { const next = { ...n, [k]: v }; setN(next); onChange(Object.values(next).some((x) => x != null) ? NOTES.reduce((a, d) => a + d * (next[d] || 0), next.koin || 0) : null); };
  return (
    <>
      <Seg label="Counting method" value={mode} onChange={(m) => { setMode(m); setN({}); onChange(null); }} options={[['pecahan', 'By denomination'], ['total', 'Enter total']]} />
      {mode === 'total' ? <Field label={label}><Money autoFocus required value={value} onChange={onChange} /></Field> : <>
        <div className="notes">
          {NOTES.map((d, i) => <label key={d}><span>{nf(d)}</span><input inputMode="numeric" autoFocus={!i} placeholder="0" aria-label={`Number of notes ${nf(d)}`} value={n[d] ?? ''} onChange={(e) => { const s = e.target.value.replace(/\D/g, '').slice(0, 5); set(d, s ? Number(s) : null); }} /></label>)}
          <label><span>Coins</span><input inputMode="numeric" placeholder="Rp0" aria-label="Total coins" value={n.koin == null ? '' : nf(n.koin)} onChange={(e) => { const s = e.target.value.replace(/\D/g, '').slice(0, 9); set('koin', s ? Number(s) : null); }} /></label>
        </div>
        <div className="sum"><span>{label}</span><b>{value == null ? '-' : rp(value)}</b></div></>}
    </>
  );
}

/** Belanja bahan hanya muncul di sini kalau dibayar tunai; yang dari Bank tidak menyentuh laci. */
const drawerName = (r) => (r.category === 'Penjualan' ? 'Cash sales' : r.category === 'Belanja bahan' ? `Ingredient purchase (${r.n})` : tr(r.category));
const HINTS = { QRIS: 'Lihat di aplikasi QRIS', Kartu: 'Lihat di mesin EDC' };
/** Selisih semua cara bayar dalam satu shift. Shift lama belum punya hitungan nontunai (diff null). */
export const diffs = (s) => [{ method: 'Tunai', diff: s.diff }, ...s.noncash].filter((m) => m.diff !== null);
export const DiffTag = ({ diff }) => <span className={'tag ' + (diff < 0 ? 'fail' : diff ? 'over' : 'good')}>{diffText(diff)}</span>;
export const diffText = (d) => (d ? `${d < 0 ? 'Short' : 'Over'} ${rp(Math.abs(d))}` : 'Balanced');

/** Rincian shift; memakai gaya struk supaya bisa langsung dicetak. */
export function ShiftReceipt({ s }) {
  const { settings } = useApp();
  const time = (t) => `${fdate(t)}, ${ftime(t)}`;
  return (
    <div className="receipt">
      <h3>{settings.name}</h3><p className="c">Shift report</p><hr />
      <p><span>Cashier</span><span>{s.cashier}</span></p>
      <p><span>Opened</span><span>{time(s.opened_at)}</span></p>
      <p><span>Closed</span><span>{s.closed_at ? time(s.closed_at) : 'Still open'}</span></p>
      {s.closed_by && s.closed_by !== s.cashier && <p><span>Closed by</span><span>{s.closed_by}</span></p>}
      <hr />
      <p className="nm">Sales</p>
      {s.methods.map((m) => <p key={m.method}><span>{tr(m.method)} ({m.n})</span><span>{nf(m.total)}</span></p>)}
      <p><b>Total</b><b>{nf(s.methods.reduce((a, m) => a + m.total, 0))}</b></p>
      {s.discount > 0 && <p><span>Discounts given</span><span>{nf(s.discount)}</span></p>}
      <hr />
      <p className="nm">Cash in drawer</p>
      <p><span>Opening cash</span><span>{nf(s.opening)}</span></p>
      {s.drawer.map((r) => <p key={r.kind + r.category}><span>{drawerName(r)}</span><span>{r.kind === 'in' ? '+' : '−'}{nf(r.amount)}</span></p>)}
      <p><span>Expected</span><span>{nf(s.expected)}</span></p>
      {s.closed_at && <><p><span>Counted</span><span>{nf(s.counted)}</span></p><p className="nm"><span>Cash difference</span><span>{diffText(s.diff)}</span></p></>}
      {s.noncash.map((m) => <div key={m.method}><hr /><p className="nm">{tr(m.method)}</p>
        {m.refund > 0 && <p><span>Refunds</span><span>−{nf(m.refund)}</span></p>}
        <p><span>Expected</span><span>{nf(m.expected)}</span></p>
        {m.diff !== null && <><p><span>Received</span><span>{nf(m.counted)}</span></p><p className="nm"><span>{tr(m.method)} difference</span><span>{diffText(m.diff)}</span></p></>}</div>)}
      {s.note && <><hr /><p>{s.note}</p></>}
    </div>
  );
}

export function ShiftModal({ onClose }) {
  const { shift, user, refresh } = useApp();
  const [amount, setAmount] = useState(null);
  const [closed, setClosed] = useState(null);
  const [busy, act] = useAct();
  const { current: s, last } = shift;

  if (closed) return (
    <Modal key="hasil" title="Shift closed" onClose={onClose}><div className="stack">
      <div className="people">{diffs(closed).map((m) => <div key={m.method}><b>{tr(m.method)}</b><DiffTag diff={m.diff} /></div>)}</div>
      <ShiftReceipt s={closed} />
      <div className="row2"><button type="button" className="btn soft" onClick={() => print()}>Print</button><button type="button" className="btn main" onClick={onClose}>Done</button></div>
    </div></Modal>
  );
  if (!s) return (
    <Modal title="Open shift" onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); act(async () => { await api('/shift/open', 'POST', { opening: amount }); await refresh(); onClose(); }, 'Shift opened'); }}>
        <p className="muted">Hitung uang yang ada di laci sebelum mulai berjualan.{last ? ` Shift terakhir (${last.cashier}, ${fdate(last.closed_at)}) ditutup dengan ${rp(last.counted)}.` : ''}</p>
        <CountCash label="Opening cash" value={amount} onChange={setAmount} />
        <button className="btn main big" disabled={busy || amount == null}>Open shift</button>
      </form>
    </Modal>
  );
  if (!s.mine && user.role !== 'admin') return (
    <Modal title={'Shift ' + s.cashier} onClose={onClose}><div className="stack">
      <p>Shift ini dibuka {fdate(s.opened_at)} pukul {ftime(s.opened_at)} dan belum ditutup. {s.cashier} atau admin perlu menutupnya sebelum Anda bisa membuka shift sendiri.</p>
      <button type="button" className="btn main" onClick={onClose}>Got it</button></div></Modal>
  );
  return <Modal title={s.mine ? 'Close shift' : 'Close shift: ' + s.cashier} onClose={onClose}><CloseForm id={s.id} onClosed={setClosed} /></Modal>;
}

const DrawerLines = ({ s }) => <>
  <p><span>Opening cash</span><span>{rp(s.opening)}</span></p>
  {s.drawer.map((r) => <p key={r.kind + r.category}><span>{drawerName(r)}</span><span>{r.kind === 'in' ? '+' : '−'}{rp(r.amount)}</span></p>)}
</>;

/** Total transaksi tampil supaya mudah dicocokkan. Selisih langsung terlihat, dan alasannya wajib sebelum shift bisa ditutup. */
function CloseForm({ id, onClosed }) {
  const { refresh } = useApp();
  const [s] = useData('/shift', 10000); // perangkat lain bisa saja masih menerima pembayaran
  const [amount, setAmount] = useState(null);
  const [other, setOther] = useState({});
  const [note, setNote] = useState('');
  const [busy, act] = useAct();
  if (!s) return <Skeleton />;
  const cash = amount == null ? null : amount - s.expected;
  const diff = (m) => (other[m.method] ?? 0) - m.expected;
  const off = !!cash || s.noncash.some((m) => (other[m.method] != null || !m.expected) && diff(m));
  const save = (e) => { e.preventDefault(); act(async () => { onClosed(await api('/shift/close', 'POST', { id, counted: amount, noncash: Object.fromEntries(s.noncash.map((m) => [m.method, other[m.method] ?? 0])), note })); await refresh(); }, 'Shift closed'); };
  return (
    <form className="stack" onSubmit={save}>
      <p className="muted">Dibuka {fdate(s.opened_at)} pukul {ftime(s.opened_at)}. Hitung uangnya, lalu cocokkan dengan total di bawah.</p>
      <h3>Transactions</h3>
      <div className="lines">{s.methods.map((m) => <p key={m.method}><span>{tr(m.method)} ({m.n})</span><span>{rp(m.total)}</span></p>)}
        <p className="total"><b>Total ({s.methods.reduce((a, m) => a + m.n, 0)})</b><b>{rp(s.methods.reduce((a, m) => a + m.total, 0))}</b></p></div>
      <h3>Cash in drawer</h3>
      <div className="lines"><DrawerLines s={s} /><p className="total"><b>Expected in drawer</b><b>{rp(s.expected)}</b></p></div>
      <CountCash label="Counted in drawer" value={amount} onChange={setAmount} />
      {cash != null && <div className="between" role="status"><b>Cash difference</b><DiffTag diff={cash} /></div>}
      <h3>Non-cash received</h3>
      {s.noncash.map((m) => <div className="tally" key={m.method}><span><b>{tr(m.method)}</b><small>Expected {rp(m.expected)}{m.refund > 0 && ` after ${rp(m.refund)} refunds`}</small><small>{HINTS[m.method]}</small>{other[m.method] != null && <DiffTag diff={diff(m)} />}</span>
        <Money aria-label={'Total ' + tr(m.method)} placeholder="0" required={m.expected > 0} value={other[m.method]} onChange={(v) => setOther({ ...other, [m.method]: v })} /></div>)}
      <Field label={off ? 'Reason for the difference (required)' : 'Note (optional)'} hint={off ? 'Ada yang tidak cocok. Tulis alasannya supaya shift bisa ditutup.' : undefined}><input required={off} maxLength={200} value={note} onChange={(e) => setNote(e.target.value)} /></Field>
      <button className="btn main big" disabled={busy || amount == null || (off && !note.trim())}>Close shift</button>
    </form>
  );
}
