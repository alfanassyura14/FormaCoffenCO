import { useState } from 'react';
import { api, useAct, useApp } from '../lib.js';
import { locate } from '../face.js';
import { Field } from '../ui.jsx';

export default function Setelan() {
  const { settings, refresh, toast } = useApp();
  const [v, setV] = useState(settings);
  const [busy, act] = useAct();
  const set = (k) => (e) => setV({ ...v, [k]: e.target.value });
  const num = (x) => (x === '' ? null : Number(x));
  const here = () => act(async () => { const p = await locate(); setV((o) => ({ ...o, place_lat: p.lat.toFixed(6), place_lng: p.lng.toFixed(6) })); return p; }).then((p) => p && toast(`Location found, accurate to ${Math.round(p.accuracy)} m. Save to use it.`));
  const save = (e) => { e.preventDefault(); act(async () => { await api('/settings', 'PUT', { ...v, tax_rate: Number(v.tax_rate), place_lat: num(v.place_lat), place_lng: num(v.place_lng), place_radius: Number(v.place_radius) }); await refresh(); }, 'Settings saved'); };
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
        <div className="card-head"><h2>Attendance location</h2><button type="button" className="link" disabled={busy} onClick={here}>Use my location</button></div>
        <div className="row2"><Field label="Latitude"><input type="number" step="any" min="-90" max="90" required={v.place_lng !== ''} value={v.place_lat} onChange={set('place_lat')} /></Field>
          <Field label="Longitude"><input type="number" step="any" min="-180" max="180" required={v.place_lat !== ''} value={v.place_lng} onChange={set('place_lng')} /></Field></div>
        <Field label="Distance limit (metres)" hint="Absen ditolak kalau lebih jauh dari ini."><input type="number" required min="20" max="2000" value={v.place_radius} onChange={set('place_radius')} /></Field>
        <p className="muted">Tekan Use my location saat berada di kafe, atau salin angkanya dari Google Maps.</p>
        <button className="btn main big" disabled={busy}>Save settings</button>
      </form></div>
    </main>
  );
}
