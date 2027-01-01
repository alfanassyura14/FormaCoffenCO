import { useEffect, useRef, useState } from 'react';
import { nf, presets, rp, tr, typeName, useAct } from './lib.js';

const PATHS = {
  kasir: 'M5 9h12v6a5 5 0 0 1-5 5h-2a5 5 0 0 1-5-5zM17 10.500h1.500a2.500 2.500 0 0 1 0 5H17M9 3v2.500M13 3v2.500',
  barista: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9.500 8h5M9.500 12h5',
  dashboard: 'M4 11l8-7 8 7v8a1.500 1.500 0 0 1-1.500 1.500h-13A1.500 1.500 0 0 1 4 19zM9.500 20v-6h5v6',
  menu: 'M5 5.500A2.500 2.500 0 0 1 7.500 3H19v18H7.500A2.500 2.500 0 0 1 5 18.500zM5 18.500A2.500 2.500 0 0 1 7.500 16H19M9 8h6',
  stok: 'M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8',
  po: 'M9 4h6v3H9zM9 5.500H5V21h14V5.500h-4M8.500 12h7M8.500 16h4',
  supplier: 'M3 6h11v11H3zM14 10h4l3 3.500V17h-7M5.500 18.500a2 2 0 1 0 4 0 2 2 0 1 0-4 0M15.500 18.500a2 2 0 1 0 4 0 2 2 0 1 0-4 0',
  refund: 'M4 9h11a5 5 0 0 1 0 10H8M8 5L4 9l4 4',
  absen: 'M4 8V5.500A1.500 1.500 0 0 1 5.500 4H8M16 4h2.500A1.500 1.500 0 0 1 20 5.500V8M20 16v2.500a1.500 1.500 0 0 1-1.500 1.500H16M8 20H5.500A1.500 1.500 0 0 1 4 18.500V16M9 9.500v1M15 9.500v1M9 14.500c1.700 1.400 4.300 1.400 6 0',
  jadwal: 'M4 6h16v14H4zM4 10.500h16M8.500 3.500V8M15.500 3.500V8M8 14.500h3',
  cuti: 'M4 19h16M6 19c0-6 3-9 6-9M12 10c-1-3-4-4-6-2.500M12 10c-3-1-6 0-6.500 2.500M12 10c1-3 4-4 6-2.500M12 10c3-1 6 0 6.500 2.500M12 10V9',
  laporan: 'M5 20V10M12 20V4M19 20v-7',
  pengguna: 'M8 8a4 4 0 1 0 8 0 4 4 0 1 0-8 0M4 20.500c0-4 3.500-6 8-6s8 2 8 6',
  setelan: 'M4 7h9M17 7h3M4 17h3M11 17h9M13 7a2 2 0 1 0 4 0 2 2 0 1 0-4 0M7 17a2 2 0 1 0 4 0 2 2 0 1 0-4 0',
  lain: 'M5 12h.01M12 12h.01M19 12h.01',
  cari: 'M4 11a7 7 0 1 0 14 0 7 7 0 1 0-14 0M16 16l4.500 4.500',
  ciut: 'M4 5h16v14H4zM9 5v14M16 9.500L13.500 12l2.500 2.500', lebar: 'M4 5h16v14H4zM9 5v14M13.500 9.500L16 12l-2.500 2.500',
  bawah: 'M6 9l6 6 6-6',
  tutup: 'M6 6l12 12M18 6L6 18', plus: 'M12 5v14M5 12h14', minus: 'M5 12h14', cek: 'M5 12.500l4.500 4.500L19 7.500', panah: 'M5 12h14M13 6l6 6-6 6', hapus: 'M9 5h11v14H9l-6-7zM12 9.500l5 5M17 9.500l-5 5',
  Tunai: 'M3 7h18v10H3zM9.500 12a2.500 2.500 0 1 0 5 0 2.500 2.500 0 1 0-5 0M6 10v4M18 10v4',
  QRIS: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2M20 14v2M14 20h2M19 19h1v1',
  Kartu: 'M3 7.500A1.500 1.500 0 0 1 4.500 6h15A1.500 1.500 0 0 1 21 7.500v9a1.500 1.500 0 0 1-1.500 1.500h-15A1.500 1.500 0 0 1 3 16.500zM3 10.500h18M7 15h3',
};
export const Icon = ({ name, size = 22 }) => (
  <svg aria-hidden="true" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={name === 'lain' ? 3.5 : 2} strokeLinejoin="round" strokeLinecap="round"><path d={PATHS[name]} /></svg>
);
/** Angka utama halaman: "Rp" di atas blok merah. */
export const Amount = ({ value }) => { const [sign, digits] = rp(value).split('Rp'); return <b className="amt">{sign}<i>Rp</i>{digits}</b>; };
export const Search = ({ value, onChange, label, ...rest }) => (
  <label className="search"><Icon name="cari" size={18} /><input type="search" aria-label={label} placeholder={label} value={value} onChange={(e) => onChange(e.target.value)} {...rest} /></label>
);
export const Skeleton = () => <main aria-busy="true"><div className="sk" style={{ height: 48, width: 260 }} /><div className="sk" style={{ height: 120 }} /><div className="sk" style={{ flex: 1, minHeight: 200 }} /></main>;

/** Foto unggahan bila ada, selain itu ilustrasi bawaan. */
export const MenuImg = ({ m }) => <img className="pic" alt="" loading="lazy" src={m.photo ? `/api/menu/${m.id}/photo?v=${m.photo}` : `/menu/${m.art}.svg`} />;

export function Modal({ title, onClose, children, wide, drawer }) {
  const ref = useRef();
  useEffect(() => { const d = ref.current; d.showModal(); return () => d.close(); }, []);
  return (
    <dialog ref={ref} onMouseDown={(e) => { if (drawer && e.target === ref.current) onClose(); }} className={'modal' + (wide ? ' wide' : '') + (drawer ? ' drawer' : '')} aria-label={title} onCancel={(e) => { e.preventDefault(); onClose(); }}>
      <div className="modal-head"><h2>{title}</h2><button type="button" className="x" aria-label="Close" onClick={onClose}><Icon name="tutup" size={18} /></button></div>
      {children}
    </dialog>
  );
}

export const Field = ({ label, children, hint }) => <label className="field"><span>{label}</span>{children}{hint && <small>{hint}</small>}</label>;

/** Input rupiah: value berupa angka, atau null saat kosong. */
export const Money = ({ value, onChange, ...rest }) => (
  <span className="money"><i>Rp</i><input inputMode="numeric" value={value == null ? '' : value.toLocaleString('id-ID')} onChange={(e) => { const s = e.target.value.replace(/\D/g, '').slice(0, 12); onChange(s ? Number(s) : null); }} {...rest} /></span>
);

export const Seg = ({ value, onChange, options, label }) => (
  <div className="seg" role="group" aria-label={label}>{options.map((o) => { const [v, t] = Array.isArray(o) ? o : [o, o]; return <button type="button" key={v} aria-pressed={v === value} onClick={() => onChange(v)}>{t}</button>; })}</div>
);

export function Confirm({ title, text, yes, onYes, onClose, reason, soft }) {
  const [busy, act] = useAct();
  const [why, setWhy] = useState('');
  return (
    <Modal title={title} onClose={onClose}>
      <form className="stack" onSubmit={(e) => { e.preventDefault(); act(() => onYes(why)).then((ok) => ok && onClose()); }}>
        <p className="muted">{text}</p>
        {reason && <Field label="Reason"><input required autoFocus value={why} onChange={(e) => setWhy(e.target.value)} /></Field>}
        <div className="row2"><button type="button" className="btn soft" onClick={onClose}>Back</button><button className={'btn ' + (soft ? 'main' : 'danger')} disabled={busy}>{yes}</button></div>
      </form>
    </Modal>
  );
}

export function Range({ value, onChange }) {
  return (
    <div className="range">
      <div className="seg" role="group" aria-label="Period">{presets().map(([t, a, b]) => <button type="button" key={t} aria-pressed={value[0] === a && value[1] === b} onClick={() => onChange([a, b])}>{t}</button>)}</div>
      <input type="date" aria-label="From date" value={value[0]} max={value[1]} onChange={(e) => e.target.value && onChange([e.target.value, e.target.value > value[1] ? e.target.value : value[1]])} />
      <span className="muted">to</span>
      <input type="date" aria-label="To date" value={value[1]} min={value[0]} onChange={(e) => e.target.value && onChange([e.target.value < value[0] ? e.target.value : value[0], e.target.value])} />
    </div>
  );
}

/** Diagram batang satu seri dengan tooltip, dan tampilan tabel. */
export function Bars({ title, rows, format, axis, every = 1, head }) {
  const [table, setTable] = useState(false);
  const [tip, setTip] = useState(null);
  const max = Math.max(...rows.map((r) => r.value), 0);
  const mag = 10 ** Math.floor(Math.log10(max || 1)), top = max ? Math.max((mag > 1 ? [1, 2, 5, 10] : [2, 4, 6, 10]).find((k) => k * mag >= max) * mag, 2) : 1;
  return (
    <section className="card">
      <div className="card-head"><h2>{title}</h2><button type="button" className="link" onClick={() => setTable(!table)}>{table ? 'View chart' : 'View table'}</button></div>
      {table ? (
        <div className="chart-table"><table><thead><tr><th>{head[0]}</th><th className="r">{head[1]}</th></tr></thead><tbody>{rows.map((r) => <tr key={r.key}><td>{r.name}</td><td className="r">{format(r.value)}</td></tr>)}</tbody></table></div>
      ) : (
        <div className="chart">
          {[1, 0.5, 0].map((f) => <div key={f} className="grid" style={{ bottom: `calc(24px + (100% - 32px) * ${f})` }}><span>{max || !f ? axis(top * f) : ''}</span></div>)}
          {!max && <p className="chart-empty">No sales yet</p>}
          <div className="bars" onMouseLeave={() => setTip(null)}>
            {rows.map((r, i) => (
              <div key={r.key} className="slot" tabIndex={0} role="img" aria-label={`${r.name}: ${format(r.value)}`} onMouseEnter={() => setTip(i)} onFocus={() => setTip(i)} onBlur={() => setTip(null)}>
                <div className="plot"><div className="bar" style={{ height: `${Math.max(0, (r.value / top) * 100)}%` }} />
                  {tip === i && <div className={'tip' + (i > rows.length * 0.7 ? ' left' : i < rows.length * 0.3 ? ' right' : '')} style={{ bottom: `min(${(Math.max(0, r.value) / top) * 100}% + 8px, 100% - 48px)` }}><b>{format(r.value)}</b><span>{r.name}</span></div>}
                </div>
                <span className="tick">{i % every === 0 ? r.label : ''}</span>
              </div>
            ))}
          </div>
        </div>
      )}
    </section>
  );
}

/** Panjang kertas mengikuti isi struk, karena CSS tidak bisa menulis "80mm x secukupnya". Minimal 81 mm supaya tidak dianggap mendatar. */
addEventListener('beforeprint', () => {
  document.getElementById('kertas')?.remove();
  const r = document.querySelector('.receipt');
  if (!r) return;
  const mm = Math.max(81, Math.ceil((r.offsetHeight * 25.4) / 96) + 3);
  document.head.append(Object.assign(document.createElement('style'), { id: 'kertas', textContent: `@page { size: 80mm ${mm}mm; margin: 4mm; }` }));
});

export function Receipt({ order, settings }) {
  return (
    <div className="receipt">
      <img className="logo" src="/source/logo-struk.png" alt={settings.name} width="1400" height="576" />
      {settings.address && <p className="c">{settings.address}</p>}
      <hr />
      <p><span>{order.code}</span><span>{typeName(order)}</span></p>
      <p><span>{order.paid_at.slice(0, 10).split('-').reverse().join('/')} {order.paid_at.slice(11, 16)}</span><span>{order.customer}</span></p>
      {order.cashier && <p><span>Cashier</span><span>{order.cashier}</span></p>}
      <hr />
      {order.items.map((i) => <div key={i.id}><p className="nm">{i.name}</p>{i.options.length > 0 && <p>{i.options.map((o) => o.name).join(', ')}</p>}<p><span>{i.qty} × {nf(i.price)}</span><span>{nf(i.qty * i.price)}</span></p></div>)}
      <hr />
      <p><span>Subtotal</span><span>{nf(order.subtotal)}</span></p>
      {order.discount > 0 && <p><span>Discount</span><span>−{nf(order.discount)}</span></p>}
      <p><span>PB1</span><span>{nf(order.tax)}</span></p>
      <p className="tot"><span>Total</span><span>{rp(order.total)}</span></p>
      <><p><span>{tr(order.method)}</span><span>{nf(order.received)}</span></p>{order.method === 'Tunai' && <p><span>Change</span><span>{nf(order.change)}</span></p>}</>
      <hr />
      <p className="c">{order.status === 'void' ? (order.refund ? 'TRANSACTION REFUNDED' : 'TRANSACTION VOIDED') : settings.footer}</p>
      {order.status !== 'void' && settings.wifi_name && <><hr /><p><span>WiFi</span><b>{settings.wifi_name}</b></p>{settings.wifi_password && <p><span>Password</span><b>{settings.wifi_password}</b></p>}</>}
    </div>
  );
}
