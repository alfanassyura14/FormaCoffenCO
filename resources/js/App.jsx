import { Fragment, Suspense, lazy, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { api, Ctx, poll } from './lib.js';
import { MENUS, grouped } from './nav.js';
import { welcome } from './splash.js';
import { Icon, Modal, Skeleton } from './ui.jsx';
import { Account } from './Account.jsx';
import Login from './pages/Login.jsx';
import PayModal from './PayModal.jsx';
import { ShiftModal } from './Shift.jsx';

/** Tiap halaman diunduh terpisah, jadi layar pertama ringan. Halaman yang boleh dibuka disiapkan di latar setelah masuk. */
const FILES = {
  kasir: () => import('./pages/Kasir.jsx'),
  barista: () => import('./pages/Barista.jsx'),
  dashboard: () => import('./pages/Dashboard.jsx'),
  refund: () => import('./pages/Refund.jsx'),
  laporan: () => import('./pages/Laporan.jsx'),
  absen: () => import('./pages/Absen.jsx'),
  jadwal: () => import('./pages/Jadwal.jsx'),
  cuti: () => import('./pages/Cuti.jsx'),
  stok: () => import('./pages/Stok.jsx'),
  po: () => import('./pages/PurchaseOrder.jsx'),
  menu: () => import('./pages/MasterMenu.jsx'),
  supplier: () => import('./pages/Supplier.jsx'),
  pengguna: () => import('./pages/Pengguna.jsx'),
  setelan: () => import('./pages/Setelan.jsx'),
};
const loaded = {};
const load = (k) => (loaded[k] ??= FILES[k]().catch((e) => { delete loaded[k]; throw e; }));
const PAGES = Object.fromEntries(Object.keys(FILES).map((k) => [k, lazy(() => load(k).catch(() => ({ default: NotLoaded })))]));
function NotLoaded() {
  return <main><p>This page could not be loaded. Check the connection, then reload.</p><button type="button" className="btn main" onClick={() => location.reload()}>Reload</button></main>;
}
/** Halaman pertama setelah masuk: admin ke Dashboard, yang lain ke menu pertama miliknya. */
const home = (user) => (user.role === 'admin' ? 'dashboard' : MENUS.find(([k]) => user.menus.includes(k))[0]);
const route = () => location.hash.slice(2);

/** Sidebar: ramping di layar sempit, dan bisa ditutup total. Pilihan buka/tutup diingat. Di HP menjadi menu bawah yang selalu tampil. */
const useMedia = (q) => { const [on, set] = useState(() => matchMedia(q).matches); useEffect(() => { const m = matchMedia(q), f = () => set(m.matches); f(); m.addEventListener('change', f); return () => m.removeEventListener('change', f); }, [q]); return on; };
function useSidebar() {
  const phone = useMedia('(max-width: 900px)'), slim = useMedia('(max-width: 1360px), (max-height: 719px)');
  const [saved, setSaved] = useState(() => localStorage.getItem('sidebar'));
  const closed = !phone && saved === 'tutup';
  return { phone, slim, closed, toggle: () => { const v = closed ? 'buka' : 'tutup'; localStorage.setItem('sidebar', v); setSaved(v); } };
}

/** Kelompok sidebar yang dilipat. Pilihannya diingat. */
function useFolded() {
  const [list, setList] = useState(() => { try { return JSON.parse(localStorage.getItem('sidebar-lipat')) || []; } catch { return []; } });
  return [list, (g) => { const next = list.includes(g) ? list.filter((x) => x !== g) : [...list, g]; localStorage.setItem('sidebar-lipat', JSON.stringify(next)); setList(next); }];
}

const EMPTY = { type: 'takeaway', items: [], customer: '' };

export default function App() {
  const [page, setPage] = useState(route);
  const side = useSidebar();
  const [folded, fold] = useFolded();
  const [peek, setPeek] = useState(null); // sidebar ramping (tablet): kelompok yang dibuka sebelum pindah halaman
  const [auth, setAuth] = useState(null);
  const [boot, setBoot] = useState(null);
  const [down, setDown] = useState('');
  const [note, setNote] = useState(null);
  const [paying, setPaying] = useState(null);
  const [panel, setPanel] = useState(null);
  const [draft, setDraft] = useState(EMPTY);
  const [refundOrder, setRefundOrder] = useState(null); // transaksi dari Reports yang akan di-refund
  const [waiting, setWaiting] = useState({}); // menu => jumlah yang menunggu admin
  const timer = useRef();

  const toast = useCallback((text, bad) => { clearTimeout(timer.current); setNote({ text, bad }); timer.current = setTimeout(() => setNote(null), bad ? 6000 : 2800); }, []);
  const refresh = useCallback(async () => { try { setBoot(await api('/boot')); setDown(''); } catch (e) { setDown(e.message); } }, []);
  const enter = useCallback(async () => {
    try { const a = await api('/auth'); if (a.user) await refresh(); setAuth(a); setDown(''); } catch (e) { setDown(e.message); }
  }, [refresh]);
  // Setiap kali masuk, mulai dari halaman utama sesuai perannya. Animasi logo menutupi layar selama datanya dimuat.
  const signIn = useCallback((user) => { location.hash = '/' + home(user); setPage(home(user)); const ready = enter(); welcome(ready); return ready; }, [enter]);
  // Sesi habis: kembali ke halaman masuk, draf pesanan tetap ada.
  const leave = useCallback(() => { setBoot(null); setPaying(null); setPanel(null); enter(); }, [enter]);
  const go = useCallback((p) => { location.hash = '/' + p; }, []);
  const inside = !!auth?.user;
  useEffect(() => { enter(); addEventListener('pos-keluar', leave); return () => removeEventListener('pos-keluar', leave); }, [enter, leave]);
  useEffect(() => { const f = () => { setPage(route()); setPeek(null); if (inside) refresh(); }; addEventListener('hashchange', f); return () => removeEventListener('hashchange', f); }, [inside, refresh]);

  // Akun keluar sendiri 24 jam setelah masuk. Jamnya dicek berkala karena tablet yang tidur menghentikan timer panjang.
  const left = boot?.session_left;
  useEffect(() => {
    if (left == null) return;
    const end = Date.now() + left * 1000;
    const check = () => { if (Date.now() < end) return; clearInterval(t); leave(); toast('Signed out automatically after 24 hours. Please sign in again.', true); };
    const t = setInterval(check, 15000);
    document.addEventListener('visibilitychange', check);
    return () => { clearInterval(t); document.removeEventListener('visibilitychange', check); };
  }, [boot, left, leave, toast]);

  // Admin diberi tahu saat ada pengajuan refund atau cuti baru, di halaman mana pun.
  const isAdmin = boot?.user.role === 'admin', known = useRef({});
  useEffect(() => { known.current = boot?.waiting ?? {}; setWaiting(known.current); }, [boot]);
  useEffect(() => {
    if (!isAdmin) return;
    return poll(async () => {
      try { const now = await api('/waiting'); for (const [k, text] of [['refund', 'refund'], ['cuti', 'leave']]) if (now[k] > (known.current[k] ?? 0)) toast(`New ${text} request waiting for approval`); known.current = now; setWaiting(now); } catch { /* dicoba lagi berikutnya */ }
    }, 30000);
  }, [isAdmin, toast]);

  // Setelah layar pertama tampil, siapkan halaman lain supaya pindah menu langsung terbuka.
  const menus = boot?.user.menus.join();
  useEffect(() => {
    if (!menus) return;
    const t = setTimeout(async () => { for (const k of menus.split(',')) await load(k).catch(() => {}); }, 3000);
    return () => clearTimeout(t);
  }, [menus]);

  const ctx = useMemo(() => ({
    ...boot, toast, refresh, go, draft, setDraft, refundOrder, setRefundOrder,
    refund: (order) => { setRefundOrder(order); go('refund'); }, clearDraft: () => setDraft(EMPTY),
    can: (menu) => boot?.user.menus.includes(menu),
    openShift: () => setPanel('shift'),
    pay: (order, onPaid) => setPaying({ order, onPaid }),
  }), [boot, toast, refresh, go, draft, refundOrder]);

  if (auth && !auth.user) return <Ctx.Provider value={ctx}><Login info={auth} onIn={signIn} /><Toast note={note} /></Ctx.Provider>;
  if (!auth || !boot) return <div className="loading">{down ? <><p>{down}</p><button className="btn main" onClick={enter}>Try again</button></> : <Skeleton />}</div>;
  const admin = boot.user.role === 'admin', nav = MENUS.filter(([k]) => boot.user.menus.includes(k)), groups = grouped(nav);
  const [cur, , curGroup] = nav.find(([k]) => k === page) || nav.find(([k]) => k === home(boot.user));
  const Page = PAGES[cur], count = (items) => { const n = items.reduce((a, [k]) => a + (waiting[k] ?? 0), 0); return n > 0 && <b className="count" aria-label={`${n} pending requests`}>{n}</b>; };
  // Di sidebar ramping hanya satu kelompok yang terbuka, supaya tombolnya tetap besar.
  const shutIn = (g) => !side.phone && groups.length > 1 && (side.slim ? g !== (peek ?? curGroup) : folded.includes(g));
  return (
    <Ctx.Provider value={ctx}>
      <div className={'app' + (side.slim ? ' slim' : '') + (side.closed ? ' closed' : '')}>
        {!side.phone && <button type="button" className="side-btn" aria-expanded={!side.closed} aria-label={side.closed ? 'Open sidebar' : 'Close sidebar'} title={side.closed ? 'Open sidebar' : 'Close sidebar'} onClick={side.toggle}><Icon name={side.closed ? 'lebar' : 'ciut'} /></button>}
        <nav aria-label="Main menu">
          <div className="brand"><img src="/source/logo-dark.png" alt={boot.settings.name} width="700" height="288" />{boot.demo && <small>Demo data</small>}</div>
          {groups.map(([g, items]) => { const shut = shutIn(g); return (
            <Fragment key={g}>
              {!side.phone && groups.length > 1 && <button type="button" className="group" aria-expanded={!shut} data-on={(shut && items.some(([k]) => k === cur)) || undefined} onClick={() => (side.slim ? setPeek(g) : fold(g))}>{g}{count(shut ? items : [])}<Icon name="bawah" size={16} /></button>}
              {!shut && items.map((n) => { const [k, t] = n; return <a key={k} href={'#/' + k} className={nav.indexOf(n) > 2 ? 'more' : undefined} aria-current={k === cur ? 'page' : undefined}><Icon name={k} /><span>{t}</span>{count([n])}</a>; })}
            </Fragment>); })}
          <div className="nav-end">
            <button type="button" className="me" onClick={() => setPanel('akun')}><i aria-hidden="true">{boot.user.name[0]}</i><span>{boot.user.name}<small>{admin ? 'Admin' : 'Cashier'}</small></span></button>
            {nav.length > 3 && <button type="button" className="burger" aria-expanded={panel === 'lain'} data-on={nav.findIndex(([k]) => k === cur) > 2 || undefined} onClick={() => setPanel('lain')}><Icon name="lain" /><span>More</span>{count(nav.slice(3))}</button>}
          </div>
        </nav>
        <Suspense fallback={<main><Skeleton /></main>}><Page /></Suspense>
      </div>
      {panel === 'lain' && <Modal title="More" onClose={() => setPanel(null)}><div className="sheet-nav">
        {grouped(nav.slice(3)).map(([g, items]) => <Fragment key={g}><h3>{g}</h3>{items.map((n) => { const [k, t] = n; return <a key={k} href={'#/' + k} aria-current={k === cur ? 'page' : undefined} onClick={() => setPanel(null)}><Icon name={k} />{t}{count([n])}</a>; })}</Fragment>)}</div></Modal>}
      {paying && <PayModal {...paying} onClose={() => setPaying(null)} />}
      {panel === 'shift' && <ShiftModal onClose={() => setPanel(null)} />}
      {panel === 'akun' && <Account onClose={() => setPanel(null)} onOut={() => { ctx.clearDraft(); leave(); }} />}
      <Toast note={note} />
    </Ctx.Provider>
  );
}

/** Popover supaya tetap tampil di atas dialog modal. */
function Toast({ note }) {
  const ref = useRef();
  useEffect(() => { const el = ref.current; if (el.matches(':popover-open')) el.hidePopover(); if (note) el.showPopover(); }, [note]);
  return <div ref={ref} popover="manual" role="status" className={'toast' + (note?.bad ? ' bad' : '')}>{note?.text}</div>;
}
