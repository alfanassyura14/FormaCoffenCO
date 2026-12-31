import { useState } from 'react';
import { api, useAct } from '../lib.js';
import { Field } from '../ui.jsx';

export default function Login({ info, onIn }) {
  const [v, setV] = useState({ name: '', username: '', password: '', again: '' });
  const [err, setErr] = useState('');
  const [busy, act] = useAct();
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const first = info.setup;
  const submit = (e) => {
    e.preventDefault(); setErr('');
    if (first && v.password !== v.again) return setErr('The passwords do not match');
    act(async () => { try { const { user } = await api(first ? '/auth/setup' : '/auth/login', 'POST', v); await onIn(user); } catch (x) { setErr(x.message); } });
  };
  return (
    <div className="login">
      <div className="login-side"><img src="/login.webp" alt="" /><p className="slogan">CRAFTED<br />IN EVERY<br />FROM</p></div>
      <form className="stack" onSubmit={submit}>
        <h1 className="login-logo"><img src="/logo.webp" alt={info.name} /></h1>
        <div className="who sm"><h2>{first ? 'Create admin account' : 'Sign in'}</h2><span>{first ? 'Akun ini bisa membuka semua halaman dan menambah pengguna lain.' : 'Pakai akun Anda untuk mulai bekerja.'}</span></div>
        {first && <Field label="Name"><input required autoFocus maxLength={60} autoComplete="name" value={v.name} onChange={set('name')} /></Field>}
        <Field label="Username"><input required autoFocus={!first} maxLength={30} autoCapitalize="none" autoComplete="username" value={v.username} onChange={set('username')} /></Field>
        <Field label="Password" hint={first ? 'Minimal 8 karakter' : undefined}><input type="password" required minLength={first ? 8 : undefined} autoComplete={first ? 'new-password' : 'current-password'} value={v.password} onChange={set('password')} /></Field>
        {first && <Field label="Repeat password"><input type="password" required autoComplete="new-password" value={v.again} onChange={set('again')} /></Field>}
        {err && <p className="err" role="alert">{err}</p>}
        <button className="btn main big" disabled={busy}>{first ? 'Create account and sign in' : 'Sign in'}</button>
        {info.demo && <div className="demo-in"><span>Demo accounts</span><div className="row2">{info.demo.map((u) => <button type="button" key={u.username} className="btn small soft" onClick={() => setV({ ...v, username: u.username, password: u.password })}>Fill in as {u.role === 'admin' ? 'admin' : 'cashier'}</button>)}</div></div>}
      </form>
    </div>
  );
}
