import { useState } from 'react';
import { api, useAct, useApp } from '../lib.js';
import { Field } from '../ui.jsx';

export default function Setelan() {
  const { settings, refresh } = useApp();
  const [v, setV] = useState(settings);
  const [busy, act] = useAct();
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const save = (e) => { e.preventDefault(); act(async () => { await api('/settings', 'PUT', { ...v, tax_rate: Number(v.tax_rate) }); await refresh(); }, 'Settings saved'); };
  return (
    <main>
      <header className="top"><h1>Settings</h1></header>
      <div className="scroll"><form className="stack narrow" onSubmit={save}>
        <Field label="Café name"><input required maxLength={60} value={v.name} onChange={set('name')} /></Field>
        <Field label="Address on receipt"><input maxLength={200} value={v.address} onChange={set('address')} /></Field>
        <Field label="PB1 tax (%)"><input type="number" min="0" max="100" step="any" required value={v.tax_rate} onChange={set('tax_rate')} /></Field>
        <Field label="Receipt closing message"><input maxLength={200} value={v.footer} onChange={set('footer')} /></Field>
        <div className="row2"><Field label="WiFi name"><input maxLength={60} autoCapitalize="none" value={v.wifi_name} onChange={set('wifi_name')} /></Field>
          <Field label="WiFi password"><input maxLength={63} autoCapitalize="none" autoCorrect="off" spellCheck={false} autoComplete="off" value={v.wifi_password} onChange={set('wifi_password')} /></Field></div>
        <p className="muted">WiFi dicetak di bagian bawah struk. Kosongkan namanya kalau tidak ingin ditampilkan.</p>
        <button className="btn main big" disabled={busy}>Save settings</button>
      </form></div>
    </main>
  );
}
