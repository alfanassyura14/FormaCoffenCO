import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';

export const Ctx = createContext(null);
export const useApp = () => useContext(Ctx);

/** Token CSRF dari cookie yang dikirim Laravel di setiap respons. */
const csrf = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

export async function api(path, method = 'GET', body, again) {
  let res;
  try {
    res = await fetch('/api' + path, { method, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': csrf(), ...(body && { 'Content-Type': body instanceof Blob ? body.type : 'application/json' }) }, body: body instanceof Blob ? body : body && JSON.stringify(body) });
  } catch { throw new Error('The server is not responding. Make sure the app is still running.'); }
  // Halaman dibiarkan terbuka sampai token kedaluwarsa: ambil token baru, lalu coba sekali lagi.
  if (res.status === 419 && !again) { await fetch('/api/auth'); return api(path, method, body, true); }
  const data = await res.json().catch(() => ({}));
  if (res.status === 401 && !path.startsWith('/auth')) dispatchEvent(new Event('pos-keluar'));
  if (!res.ok) throw new Error(data.error || 'Request failed');
  return data;
}

/** Jalankan berkala hanya selama layarnya dilihat; begitu dibuka lagi langsung disegarkan. Tablet yang ditinggal tidak membebani server. */
export function poll(fn, every) {
  const t = setInterval(() => { if (!document.hidden) fn(); }, every);
  const back = () => { if (!document.hidden) fn(); };
  document.addEventListener('visibilitychange', back);
  return () => { clearInterval(t); document.removeEventListener('visibilitychange', back); };
}

/** Ambil data dan (opsional) segarkan berkala. Respons lama yang datang terlambat diabaikan. */
export function useData(path, every) {
  const { toast } = useApp();
  const [state, setState] = useState({ path: null, data: null });
  const seq = useRef(0);
  const reload = useCallback(async (quiet) => {
    const n = ++seq.current;
    try { const data = await api(path); if (n === seq.current) setState({ path, data }); } catch (e) { if (quiet !== true && n === seq.current) toast(e.message, true); }
  }, [path, toast]);
  useEffect(() => {
    reload();
    const stop = every && poll(() => reload(true), every);
    return () => { seq.current++; if (stop) stop(); };
  }, [reload, every]);
  return [state.data, reload, state.path !== path];
}

/** Bungkus aksi: tombol terkunci selama proses, error tampil sebagai toast. */
export function useAct() {
  const { toast } = useApp();
  const [busy, setBusy] = useState(false);
  const lock = useRef(false);
  const act = async (fn, ok) => {
    if (lock.current) return;
    lock.current = true; setBusy(true);
    try { const r = await fn(); if (ok) toast(ok); return r ?? true; } catch (e) { toast(e.message, true); } finally { lock.current = false; setBusy(false); }
  };
  return [busy, act];
}

export const rp = (n) => (n < 0 ? '−' : '') + 'Rp' + Math.abs(Math.round(n || 0)).toLocaleString('id-ID');
export const nf = (n, d = 2) => (n || 0).toLocaleString('id-ID', { maximumFractionDigits: d });
export const short = (n) => (Math.abs(n) >= 1e6 ? nf(n / 1e6, 1) + 'M' : Math.abs(n) >= 1e3 ? nf(n / 1e3, 0) + 'K' : nf(n, 0));
const p = (n) => String(n).padStart(2, '0');
export const ymd = (d = new Date()) => `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
export const parse = (s) => new Date(s.length === 10 ? s + 'T12:00:00' : s);
export const fdate = (s, o = { day: 'numeric', month: 'short' }) => parse(s).toLocaleDateString('en-GB', o);
export const ftime = (s) => s.slice(11, 16);
/** Nilai yang tersimpan di database tetap apa adanya; terjemahannya hanya untuk tampilan. */
const EN = {
  Tunai: 'Cash', Kartu: 'Card', Kas: 'Cash', Penjualan: 'Sales', 'Pengembalian penjualan': 'Sales refund', 'Belanja bahan': 'Ingredient purchase', 'Pindah dana': 'Funds transfer', 'Selisih kas': 'Cash difference',
  'Modal pemilik': 'Owner capital', 'Pendapatan lain': 'Other income', 'Pinjaman diterima': 'Loan received', 'Gaji karyawan': 'Staff wages', 'Sewa tempat': 'Rent', 'Listrik & air': 'Electricity & water', Pemasaran: 'Marketing',
  Perlengkapan: 'Supplies', Perawatan: 'Maintenance', 'Beban lain': 'Other expense', 'Beli peralatan': 'Equipment purchase', 'Setor pajak PB1': 'PB1 tax payment', 'Bayar pinjaman': 'Loan repayment', 'Ambil pribadi (prive)': 'Owner withdrawal',
};
export const tr = (v) => EN[v] ?? v;
/**
 * Unduh tabel sebagai CSV. Pemisahnya koma, sesuai pengaturan Windows di toko; BOM supaya Excel membaca hurufnya dengan benar.
 * Teks yang diawali = + - @ diberi petik, supaya tidak dijalankan Excel sebagai rumus.
 */
export function downloadCsv(name, rows) {
  const cell = (v) => {
    if (typeof v === 'number') return String(v);
    const s = String(v ?? '').replace(/^(?=[=+\-@\t\r])/, "'");
    return /[,"\r\n]/.test(s) ? `"${s.replaceAll('"', '""')}"` : s;
  };
  const url = URL.createObjectURL(new Blob(['\ufeff' + rows.map((r) => r.map(cell).join(',')).join('\r\n') + '\r\n'], { type: 'text/csv;charset=utf-8' }));
  const a = Object.assign(document.createElement('a'), { href: url, download: name });
  document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 10000);
}
export const typeName = (o) => (o.type === 'dine' ? 'Dine in' : 'Takeaway');
export const mins = (s) => Math.max(0, Math.floor((Date.now() - parse(s)) / 60000));

export function presets() {
  const d = new Date(), y = d.getFullYear(), m = d.getMonth(), back = (n) => ymd(new Date(y, m, d.getDate() - n));
  return [['Today', ymd(d), ymd(d)], ['7 days', back(6), ymd(d)], ['This month', ymd(new Date(y, m, 1)), ymd(d)], ['Last month', ymd(new Date(y, m - 1, 1)), ymd(new Date(y, m, 0))]];
}

/** Tema: 'auto' mengikuti perangkat, atau dipilih sendiri dari menu akun. */
export const getTheme = () => localStorage.getItem('tema') || 'auto';
export function applyTheme(v) {
  if (v) localStorage.setItem('tema', v);
  const t = getTheme(), dark = t === 'dark' || (t === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
  document.querySelector('meta[name=theme-color]').content = dark ? '#121211' : '#FFFFFF';
}
