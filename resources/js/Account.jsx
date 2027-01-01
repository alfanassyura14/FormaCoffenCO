import { useState } from 'react';
import { api, applyTheme, getTheme, useAct, useApp } from './lib.js';
import { Field, Modal, Seg } from './ui.jsx';
import { ROLES } from './nav.js';

export function Account({ onClose, onOut }) {
  const { user, shift } = useApp();
  const [v, setV] = useState(null);
  const [theme, setTheme] = useState(getTheme);
  const [busy, act] = useAct();
  return (
    <Modal title="My account" onClose={onClose}><div className="stack">
      <div className="who"><b className="nm">{user.name}</b><span>{user.username}, {ROLES[user.role]}</span></div>
      {!v && shift.current?.mine && <p className="muted">Shift Anda masih buka. Tutup dulu dari halaman Cashier kalau sudah selesai bekerja.</p>}
      {!v && <div className="field"><span>Appearance</span><Seg label="Appearance" value={theme} onChange={(t) => { setTheme(t); applyTheme(t); }} options={[['light', 'Light'], ['dark', 'Dark'], ['auto', 'Same as device']]} /></div>}
      {v ? <form className="stack" onSubmit={(e) => { e.preventDefault(); act(async () => { await api('/auth/password', 'POST', v); setV(null); }, 'Password changed'); }}>
        <Field label="Current password"><input type="password" autoFocus required autoComplete="current-password" value={v.old} onChange={(e) => setV({ ...v, old: e.target.value })} /></Field>
        <Field label="New password" hint="Minimal 8 karakter"><input type="password" required minLength={8} autoComplete="new-password" value={v.password} onChange={(e) => setV({ ...v, password: e.target.value })} /></Field>
        <div className="row2"><button type="button" className="btn soft" onClick={() => setV(null)}>Back</button><button className="btn main" disabled={busy}>Change password</button></div>
      </form> : <div className="row2"><button type="button" className="btn soft" onClick={() => setV({ old: '', password: '' })}>Change password</button><button type="button" className="btn main" disabled={busy} onClick={() => act(async () => { await api('/auth/logout', 'POST'); onOut(); })}>Sign out</button></div>}
    </div></Modal>
  );
}
