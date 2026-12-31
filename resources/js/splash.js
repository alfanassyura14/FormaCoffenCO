/**
 * Animasi logo FORMA satu layar penuh.
 * welcome(ready)  : setelah masuk; panel merah terisi selama data dimuat, lalu logo terbuka.
 * payStatus()     : selama pembayaran disimpan. done() setelah server menerima, stop() kalau gagal.
 * Keduanya memakai <dialog> supaya tampil di atas modal. Ketuk atau tekan tombol untuk melewati.
 */
import { F, TAG, WORD } from './logo-paths.js';

const PW = 115.6, H = 288, RISE = 700, EXIT = 1100;
const clamp = (x) => Math.min(1, Math.max(0, x));
const seg = (t, from, dur) => clamp((t - from) / dur);
const out = (x) => (x >= 1 ? 1 : 1 - 2 ** (-10 * x));
const inOut = (x) => (x < 0.5 ? 4 * x ** 3 : 1 - (-2 * x + 2) ** 3 / 2);
const still = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
const set = (el, attrs) => Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
const path = (d, extra = '') => `<path fill-rule="evenodd" d="${d}" ${extra}/>`;

function open(kind, label, width, behind, front, text = '') {
  const el = document.createElement('dialog');
  el.className = 'splash ' + kind;
  el.setAttribute('aria-label', label);
  el.innerHTML = `<svg viewBox="0 0 ${width} ${H}" aria-hidden="true"><defs><clipPath id="sp-fill"><rect data-k="clip" width="${PW}"/></clipPath><clipPath id="sp-word"><rect x="${PW}" y="-20" width="700" height="260"/></clipPath><clipPath id="sp-tag"><rect x="230" y="236" width="270" height="36"/></clipPath></defs>
    <g data-k="all">${behind}<g data-k="ghost"><rect class="red" width="${PW}" height="${H}" opacity=".2"/>${path(F, 'opacity=".22"')}</g>
    <rect data-k="panel" class="red"/><g clip-path="url(#sp-fill)">${path(F, 'data-k="f"')}</g>${front}</g></svg>${text}`;
  const $ = { svg: el.querySelector('svg') };
  el.querySelectorAll('[data-k]').forEach((n) => { $[n.dataset.k] = n; });
  document.body.append(el);
  el.showModal();
  return { el, $ };
}

/** Isi merah antara lo dan hi: 0 = dasar panel, 1 = puncak. */
function fill($, lo, hi) {
  const at = { y: H * (1 - hi), height: Math.max(0, H * (hi - lo)) };
  set($.clip, at); set($.panel, { ...at, x: 0, width: PW });
}

/** Panel melebar memenuhi layar, lalu layar terangkat. gx = geseran logo dalam satuan SVG. */
function exit(el, $, t, gx = 0) {
  const b = $.svg.getBoundingClientRect(), k = b.height / H, tall = inOut(seg(t, 0, 420)), wide = inOut(seg(t, 80, 480));
  const left = -b.left / k - gx - 2, top = -b.top / k - 2, right = (innerWidth - b.left) / k - gx + 2, bottom = (innerHeight - b.top) / k + 2;
  set($.panel, { x: left * wide, y: top * tall, width: PW + (right - PW) * wide - left * wide, height: H + (bottom - H) * tall - top * tall });
  el.classList.toggle('full', t >= 560);
  el.style.clipPath = `inset(0 0 ${inOut(seg(t, 580, EXIT - 580)) * 100}% 0)`;
}

/** Jalankan frame(now, dt) sampai mengembalikan true. Dialog selalu dibersihkan, juga kalau frame gagal. */
function run(el, frame) {
  return new Promise((resolve) => {
    let last = performance.now(), over = false;
    const end = () => { if (over) return; over = true; el.close(); el.remove(); resolve(); };
    el.addEventListener('close', end);
    const tick = () => {
      if (over) return;
      const now = performance.now(), dt = Math.min(now - last, 50);
      last = now;
      try { if (frame(now, dt)) return end(); } catch (e) { end(); throw e; }
      requestAnimationFrame(tick);
    };
    tick();
  });
}

function onSkip(el, fn) {
  el.addEventListener('cancel', (e) => { e.preventDefault(); fn(); });
  el.addEventListener('pointerdown', fn);
  el.addEventListener('keydown', (e) => { if (!e.repeat) fn(); });
}

export function welcome(ready) {
  const { el, $ } = open('welcome', 'Loading', 700,
    `<g data-k="text"><g clip-path="url(#sp-word)">${WORD.map((d) => path(d, 'data-w')).join('')}</g><g clip-path="url(#sp-tag)">${TAG.map((d) => path(d, 'data-t')).join('')}</g></g>`, '');
  const word = [...el.querySelectorAll('[data-w]')], tag = [...el.querySelectorAll('[data-t]')];
  const center = 350 - PW / 2, HOLD = 1650, calm = still(), t0 = performance.now();
  let loaded = false, skip = false, p = 0, full = 0;
  Promise.resolve(ready).catch(() => {}).then(() => { loaded = true; });
  onSkip(el, () => { skip = true; });
  const slide = (n, k, axis, from) => { n.setAttribute('transform', `translate(${axis === 'x' ? from * (1 - k) : 0} ${axis === 'y' ? from * (1 - k) : 0})`); n.style.visibility = k ? 'visible' : 'hidden'; };

  return run(el, (now, dt) => {
    if (calm) { fill($, 0, 1); return loaded && (skip || now - t0 > 700); }
    // Selama data belum siap, isi panel mendekati 90% dan tidak pernah penuh.
    if (!full) {
      const goal = loaded ? 1 : 0.9 * (1 - Math.exp(-(now - t0) / 900));
      p = Math.min(1, p + Math.min(Math.max(0, goal - p) * dt / 120 + (loaded ? dt / 2500 : 0), dt / RISE));
      if (loaded && p >= 0.999) { p = 1; full = now; }
    }
    // Dilewati: langsung ke bagian penutup, tetapi tetap menunggu datanya.
    if (full && skip && now - full < HOLD) full = now - HOLD;
    const t = full ? now - full : 0, gx = center * (1 - inOut(seg(t, 80, 900)) + inOut(seg(t, HOLD, 580)));
    $.all.setAttribute('transform', `translate(${gx} 0)`);
    word.forEach((n, i) => slide(n, out(seg(t, 300 + (3 - i) * 55, 850)), 'x', -590));
    tag.forEach((n, i) => slide(n, out(seg(t, 780 + i * 28, 480)), 'y', 36));
    fill($, 0, p);
    if (t > HOLD) exit(el, $, t - HOLD, gx);
    $.text.style.display = t - HOLD >= 560 ? 'none' : '';
    return t >= HOLD + EXIT;
  });
}

export function payStatus() {
  const { el, $ } = open('paying', 'Payment status', PW, '', '<path data-k="ok" d="M27 150L49 174L89 114" pathLength="1"/>',
    '<div class="splash-text" role="status"><h2></h2><b></b><p></p></div>');
  const box = el.querySelector('.splash-text'), [title, value, note] = box.children;
  const say = (a, b, c) => { title.textContent = a; value.textContent = b; note.textContent = c; };
  const HOLD = 1500, calm = still(), t0 = performance.now();
  let result = null, stopped = false, skip = false, ph = 0, won = 0;
  $.ok.style.visibility = 'hidden';
  say('Processing payment', '', 'Mohon tunggu, jangan tutup halaman ini.');
  const slow = setTimeout(() => { if (!result) note.textContent = 'Masih menunggu server. Jangan ulangi pembayaran ini.'; }, 8000);
  onSkip(el, () => { if (won) skip = true; });

  const over = run(el, (now, dt) => {
    if (stopped) return true;
    if (!won) {
      const was = ph % 2;
      ph += (dt / RISE) * (result ? 1.6 : 1);
      // Hasil ditampilkan tepat saat panel penuh, supaya gerakannya tidak terpotong.
      if (result && (calm || (was < 1 && ph % 2 >= 1))) { won = now; say(result.title, result.value, result.note); box.classList.add('in'); }
      else { const u = ph % 2; if (calm) fill($, 0, 0.5); else fill($, inOut(seg(u, 1, 1)), inOut(seg(u, 0, 1))); return false; }
    }
    if (skip && now - won < HOLD) won = now - HOLD;
    const t = now - won;
    fill($, 0, 1);
    $.f.setAttribute('transform', `translate(0 ${calm ? -H : -H * inOut(seg(t, 0, 360))})`);
    $.ok.style.visibility = calm || t > 240 ? 'visible' : 'hidden';
    $.ok.setAttribute('stroke-dashoffset', calm ? 0 : 1 - out(seg(t, 240, 480)));
    if (calm) return t >= HOLD;
    if (t > HOLD) exit(el, $, t - HOLD);
    return t >= HOLD + EXIT;
  }).finally(() => clearTimeout(slow));

  return {
    /** Selesai setelah animasinya tertutup. */
    done: (r) => { result = r; return over; },
    stop: () => { stopped = true; return over; },
  };
}
