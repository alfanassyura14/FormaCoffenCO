import { useState } from 'react';
import { api, useAct } from '../lib.js';
import { Field } from '../ui.jsx';

export default function Login({ info, onIn }) {
  const [v, setV] = useState({ username: '', password: '' });
  const [err, setErr] = useState('');
  const [busy, act] = useAct();
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const submit = (e) => {
    e.preventDefault(); setErr('');
    act(async () => { try { const { user } = await api('/auth/login', 'POST', v); await onIn(user); } catch (x) { setErr(x.message); } });
  };
  return (
    <div className="login">
      <div className="login-side"><img src="/login.webp" alt="" /><p className="slogan">CRAFTED<br />IN EVERY<br />FROM</p></div>
      <form className="stack" onSubmit={submit}>
        <h1 className="login-logo"><img className="on-light" src="/source/logo.png" alt={info.name} width="700" height="288" /><img className="on-dark" src="/source/logo-dark.png" alt={info.name} width="700" height="288" /></h1>
        <div className="who sm"><h2>Sign in</h2><span>Pakai akun Anda untuk mulai bekerja.</span></div>
        <Field label="Username"><input required autoFocus maxLength={30} autoCapitalize="none" autoComplete="username" value={v.username} onChange={set('username')} /></Field>
        <Field label="Password"><input type="password" required autoComplete="current-password" value={v.password} onChange={set('password')} /></Field>
        {err && <p className="err" role="alert">{err}</p>}
        <button className="btn main big" disabled={busy}>Sign in</button>
        {info.demo && <div className="demo-in"><span>Demo accounts</span><div className="row2">{info.demo.map((u) => <button type="button" key={u.username} className="btn small soft" onClick={() => setV({ ...v, username: u.username, password: u.password })}>Fill in as {u.role === 'admin' ? 'admin' : 'cashier'}</button>)}</div></div>}
      </form>
    </div>
  );
}
