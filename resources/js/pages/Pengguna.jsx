import { useState } from 'react';
import { api, useAct, useApp, useData } from '../lib.js';
import { DEFAULTS, GRANTABLE, MENUS, ROLES, grouped } from '../nav.js';
import { Field, Icon, Search, Skeleton } from '../ui.jsx';
import Impor from './Impor.jsx';

export default function Pengguna() {
  const { user } = useApp();
  const [list, reload] = useData('/users');
  const [q, setQ] = useState('');
  const [edit, setEdit] = useState(null);
  const [del, setDel] = useState(null); // id yang sedang diminta konfirmasi hapus
  const [busy, act] = useAct();
  if (!list) return <Skeleton />;
  if (edit === 'impor') return <Impor kind="pengguna" onBack={() => setEdit(null)} onDone={reload} />;
  if (edit) return <Editor item={edit} onBack={() => setEdit(null)} onSaved={async () => { await reload(); setEdit(null); }} />;

  const shown = list.filter((u) => `${u.name} ${u.username} ${ROLES[u.role]}`.toLowerCase().includes(q.trim().toLowerCase()));
  const remove = (u) => act(async () => { await api('/users/' + u.id, 'DELETE'); setDel(null); await reload(); }, `${u.name} deleted`);
  return (
    <main>
      <header className="top"><h1>Users<em>{list.length}</em></h1><div className="acts">
        <Search label="Search users" value={q} onChange={setQ} />
        <button type="button" className="btn small white" onClick={() => setEdit('impor')}>Import</button>
        <button type="button" className="btn small main" onClick={() => setEdit({ name: '', username: '', role: 'kasir', active: true, menus: DEFAULTS })}>Add user</button></div></header>
      <p className="muted">Admin bisa membuka semua menu. Untuk akun lain, pilih menunya lewat Edit.</p>
      <div className="scroll card flush"><table>
        <thead><tr><th>Name</th><th className="hide-m">Username</th><th>Role</th><th className="hide-m">Status</th><th><span className="sr">Actions</span></th></tr></thead>
        <tbody>{shown.map((u) => del === u.id
          ? <tr key={u.id}><td colSpan={5}><div className="between"><span>Hapus <b>{u.name}</b>? Akunnya tidak bisa dipakai masuk lagi. Riwayat shift dan transaksinya tetap ada.</span>
            <div className="acts"><button type="button" autoFocus className="btn small soft" onClick={() => setDel(null)}>Cancel</button><button type="button" className="btn small danger" disabled={busy} onClick={() => remove(u)}>Delete</button></div></div></td></tr>
          : <tr key={u.id}><td><b>{u.name}</b>{u.id === user.id && <small>Your account</small>}</td><td className="hide-m dim">{u.username}</td><td>{ROLES[u.role]}</td>
            <td className="hide-m"><span className={'tag ' + (u.active ? 'ok' : 'warn')}>{u.active ? 'Active' : 'Inactive'}</span></td>
            <td className="r"><div className="row-acts"><button type="button" className="link" aria-label={`Edit ${u.name}`} onClick={() => { setDel(null); setEdit(u); }}>Edit</button>{u.id !== user.id && <button type="button" className="link" aria-label={`Delete ${u.name}`} onClick={() => setDel(u.id)}>Delete</button>}</div></td></tr>)}</tbody>
      </table>{!shown.length && <p className="empty">No matching users.</p>}</div>
    </main>
  );
}

function Editor({ item, onBack, onSaved }) {
  const { user, refresh } = useApp();
  const [v, setV] = useState({ ...item, active: !!item.active, password: '' });
  const [busy, act] = useAct();
  const set = (d) => setV({ ...v, ...d });
  const admin = v.role === 'admin', all = GRANTABLE.map(([k]) => k);
  // Akun admin yang diganti perannya mulai dari akses dasar, bukan semua menu.
  const setRole = (role) => set({ role, menus: role === 'admin' ? v.menus : item.role === 'admin' ? DEFAULTS : v.menus });
  const flip = (k) => set({ menus: v.menus.includes(k) ? v.menus.filter((x) => x !== k) : [...v.menus, k] });
  const count = all.filter((k) => v.menus.includes(k)).length;
  const save = (e) => { e.preventDefault(); act(async () => { const { menus, ...rest } = v; await api(v.id ? '/users/' + v.id : '/users', v.id ? 'PUT' : 'POST', admin ? rest : { ...rest, menus }); await onSaved(); if (v.id === user.id) await refresh(); }, 'User saved'); };
  // Di laptop dan tablet mendatar tombolnya di atas supaya selalu terlihat; di layar tegak di akhir formulir.
  const buttons = <><button type="button" className="btn soft" onClick={onBack}>Back</button><button form="pengguna" className="btn main" disabled={busy || (!admin && !count)}>Save</button></>;
  return (
    <main>
      <header className="top"><h1>{v.id ? 'Edit user' : 'New user'}</h1><div className="acts user-top">{buttons}</div></header>
      <div className="scroll"><form id="pengguna" className="user-form" onSubmit={save}>
        <section className="stack">
          <Field label="Name"><input autoFocus={!v.id} required maxLength={60} value={v.name} onChange={(e) => set({ name: e.target.value })} /></Field>
          <Field label="Username" hint="Dipakai untuk masuk. Minimal 3 karakter."><input required minLength={3} maxLength={30} autoCapitalize="none" autoComplete="off" value={v.username} onChange={(e) => set({ username: e.target.value })} /></Field>
          <Field label={v.id ? 'New password' : 'Password'} hint={v.id ? 'Kosongkan kalau tidak diganti' : 'Minimal 8 karakter'}><input type="password" required={!v.id} minLength={8} autoComplete="new-password" value={v.password} onChange={(e) => set({ password: e.target.value })} /></Field>
          <Field label="Role"><select value={v.role} onChange={(e) => setRole(e.target.value)}>{Object.entries(ROLES).map(([k, name]) => <option key={k} value={k}>{name}</option>)}</select></Field>
          {v.id && v.id !== user.id && <label className="check"><input type="checkbox" className="switch" checked={v.active} onChange={(e) => set({ active: e.target.checked })} />Account active</label>}
        </section>
        <section className="grants" aria-labelledby="akses">
          <div className="card-head"><div><h2 id="akses">Menu access</h2><small>{admin ? 'Admin selalu bisa membuka semua menu' : count ? `${count} of ${all.length} menus selected` : 'Select at least one menu'}</small></div>
            {!admin && <button type="button" className="link" onClick={() => set({ menus: count === all.length ? [] : all })}>{count === all.length ? 'Clear all' : 'Select all'}</button>}</div>
          {grouped(admin ? MENUS : GRANTABLE).map(([g, list]) => <div key={g} role="group" aria-label={g}><h3>{g}</h3><div className="grant-grid">{list.map(([k, name, , hint]) => { const on = admin || v.menus.includes(k); return (
            <button type="button" key={k} className="grant" aria-pressed={on} disabled={admin} onClick={() => flip(k)}><i><Icon name={k} /></i><span><b>{name}</b><small>{hint}</small></span><Icon name={on ? 'cek' : 'plus'} size={18} /></button>); })}</div></div>)}
        </section>
        <div className="row2 user-foot">{buttons}</div>
      </form></div>
    </main>
  );
}
