/*! FORMA payment: layar status pembayaran. Satu file, tanpa dependensi.
 *  FormaPayment.start()                    saat pembayaran mulai diproses
 *  FormaPayment.success({ detail, redirect })   setelah SERVER memastikan pembayaran lunas
 *  FormaPayment.fail({ detail, onRetry })       jika ditolak, batal, atau kedaluwarsa
 *  FormaPayment.close()                    tutup layar
 *
 *  Opsi start  : title, note, slowNote, slowAfter (ms, 15000), bg
 *  Opsi success: title, detail, redirect (URL), hold (ms, 2200), onDone
 *  Opsi fail   : title, detail, retryText, closeText, onRetry, onClose
 */
(function () {
  var RED = '#c20605', CREAM = '#f7f5f0', PW = 115.6, H = 288, LOOP = 2000;
  var F = 'M10.3 82.8H107.2L107.9 105.2H105.6C102 93 93.5 86.9 76 86.9H39V143.8H58C77 143.8 87.6 139.5 91.4 128.8H93.2V163.6H91.4C87.6 153 77 148.2 58 148.2H39V204C39 214.5 40.7 219 46.9 221.2V223H10.3V221.2C15.8 218.5 17.4 213 17.4 202V106C17.4 93.5 16 87.5 10.3 84.6Z';
  var reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var el, $, raf = 0, slow = 0, st, inerted = [];

  function clamp(x) { return x < 0 ? 0 : x > 1 ? 1 : x; }
  function seg(t, a, d) { return clamp((t - a) / d); }
  function out(x) { return x >= 1 ? 1 : 1 - Math.pow(2, -10 * x); }
  function inOut(x) { return x < .5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; }

  var CSS = '.fp{position:fixed;inset:0;z-index:2147483646;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:32px;padding:24px;box-sizing:border-box;overflow:hidden;color:' + CREAM + ';opacity:0;transition:opacity .25s}' +
    '.fp.on{opacity:1}.fp svg{height:min(34vh,216px);width:auto;overflow:visible;display:block;flex:none;position:relative;z-index:1}' +
    '.fp-t{text-align:center;max-width:30em;min-height:8.5em;transition:opacity .2s,transform .45s cubic-bezier(.16,1,.3,1)}' +
    '.fp-t.off{opacity:0;transform:translateY(14px);transition-duration:.18s}' +
    '.fp-t b{display:block;font-weight:500;font-size:clamp(22px,5.4vw,30px);line-height:1.25;text-wrap:balance}' +
    '.fp-t p{margin:10px 0 0;font-size:16px;line-height:1.5;opacity:.78;white-space:pre-line;font-variant-numeric:tabular-nums}' +
    '.fp-a{display:flex;flex-wrap:wrap;gap:12px;justify-content:center;margin-top:24px}.fp-a:empty{display:none}' +
    '.fp-a button{font:inherit;font-size:16px;min-height:46px;padding:0 24px;cursor:pointer;border:1px solid ' + CREAM + ';border-radius:0;background:none;color:' + CREAM + '}' +
    '.fp-a button:first-child{background:' + CREAM + ';color:#14110f}.fp-a button:focus-visible{outline:2px solid ' + CREAM + ';outline-offset:3px}' +
    '@media (prefers-reduced-motion:reduce){.fp-t{transition:none}}';

  function build(bg) {
    el = document.createElement('div');
    el.className = 'fp'; el.style.background = bg;
    el.innerHTML = '<style>' + CSS + '</style><svg viewBox="0 0 ' + PW + ' ' + H + '" aria-hidden="true" fill="' + CREAM + '">' +
      '<defs><clipPath id="fp-c"><rect data-k="c" width="' + PW + '"/></clipPath></defs>' +
      '<g data-k="ghost"><rect width="' + PW + '" height="' + H + '" fill="' + RED + '" opacity=".2"/><path d="' + F + '" opacity=".22"/></g>' +
      '<rect data-k="panel" fill="' + RED + '"/>' +
      '<g clip-path="url(#fp-c)"><path data-k="f" d="' + F + '"/></g>' +
      '<path data-k="ok" d="M27 150L49 174L89 114" fill="none" stroke="' + CREAM + '" stroke-width="10" pathLength="1" stroke-dasharray="1 2"/></svg>' +
      '<div class="fp-t off"><div role="status"><b></b><p></p></div><div class="fp-a"></div></div>';
    $ = { svg: el.querySelector('svg'), text: el.querySelector('.fp-t'), b: el.querySelector('b'), p: el.querySelector('p'), a: el.querySelector('.fp-a') };
    [].forEach.call(el.querySelectorAll('[data-k]'), function (n) { $[n.dataset.k] = n; });
    // Halaman di belakang tidak bisa diklik atau dijangkau keyboard selama layar ini tampil
    inerted = [].filter.call(document.body.children, function (n) { return !n.inert; });
    inerted.forEach(function (n) { n.inert = true; });
    document.body.appendChild(el);
    document.documentElement.style.overflow = 'hidden';
  }

  function say(title, note, buttons) {
    var s = st;
    $.text.classList.add('off');
    setTimeout(function () {
      if (s !== st) return;
      $.a.textContent = '';
      $.b.textContent = title; $.p.textContent = note || '';
      (buttons || []).forEach(function (x) {
        var n = document.createElement('button');
        n.type = 'button'; n.textContent = x[0]; n.onclick = x[1]; $.a.appendChild(n);
      });
      $.text.classList.remove('off');
      if ($.a.firstChild) $.a.firstChild.focus();
    }, reduced ? 0 : 190);
  }

  // Isi merah antara lo dan hi (0 = dasar panel, 1 = puncak)
  function fill(lo, hi) {
    var y = H * (1 - hi), h = Math.max(0, H * (hi - lo));
    [$.panel, $.c].forEach(function (n) { n.setAttribute('y', y); n.setAttribute('height', h); });
    $.panel.setAttribute('x', 0); $.panel.setAttribute('width', PW);
  }

  function tick(now) {
    raf = requestAnimationFrame(tick);
    var s = st, dt = Math.min(now - (s.last || now), 50); s.last = now;
    if (s.mode === 'wait') {
      var was = s.ph, res = s.result && now - s.t0 > 900 ? s.result : null;
      s.ph += dt / LOOP * (res ? 1.7 : 1);
      // Hasil baru ditampilkan saat panel tepat penuh (berhasil) atau tepat kosong (gagal)
      if (res && (reduced || (res.ok ? was % 1 < .5 && s.ph % 1 >= .5 : Math.floor(s.ph) > Math.floor(was)))) {
        s.mode = res.ok ? 'ok' : 'fail'; s.t1 = now; clearTimeout(slow);
        if (res.ok) say(res.title || 'Pembayaran berhasil', res.detail);
        else say(res.title || 'Pembayaran belum berhasil', res.detail || 'Silakan coba lagi atau pilih metode pembayaran lain.', [
          [res.retryText || 'Coba lagi', function () { close(res.onRetry); }],
          [res.closeText || 'Tutup', function () { close(res.onClose); }]]);
      } else {
        var u = s.ph % 1;
        if (reduced) fill(0, .5); else fill(inOut(seg(u, .5, .5)), inOut(seg(u, 0, .5)));
      }
    }
    if (s.mode === 'fail') fill(0, 0);
    if (s.mode === 'ok') {
      var t = now - s.t1, r = s.result, hold = r.hold == null ? 2200 : r.hold, e = t - 700 - hold;
      fill(0, 1);
      $.ghost.style.display = 'none';
      $.f.setAttribute('transform', 'translate(0 ' + (reduced ? -H : -H * inOut(seg(t, 60, 420))) + ')');
      $.ok.style.visibility = t > 330 || reduced ? 'visible' : 'hidden';
      $.ok.setAttribute('stroke-dashoffset', reduced ? 0 : 1 - out(seg(t, 330, 560)));
      if (e > 0) leave(e, r);
    }
  }

  // Panel melebar jadi layar merah, lalu pindah halaman atau terangkat
  function leave(e, r) {
    if (reduced) { if (!st.left) { st.left = 1; r.redirect ? location.assign(r.redirect) : close(r.onDone); } return; }
    var b = $.svg.getBoundingClientRect(), k = b.width / PW;
    var a = inOut(seg(e, 0, 420)), c = inOut(seg(e, 100, 480));
    var x0 = -b.left / k - 2, y0 = -b.top / k - 2, x1 = (innerWidth - b.left) / k + 2, y1 = (innerHeight - b.top) / k + 2;
    var x = x0 * c, y = y0 * a;
    $.panel.setAttribute('x', x); $.panel.setAttribute('y', y);
    $.panel.setAttribute('width', PW + (x1 - PW) * c - x); $.panel.setAttribute('height', H + (y1 - H) * a - y);
    if (e < 580) return;
    el.style.background = RED; $.text.style.visibility = 'hidden';
    if (r.redirect) { if (!st.left) { st.left = 1; location.assign(r.redirect); } return; }
    var l = inOut(seg(e, 620, 520));
    el.style.clipPath = 'inset(0 0 ' + l * 100 + '% 0)';
    if (l >= 1) { remove(); if (r.onDone) r.onDone(); }
  }

  function remove() {
    cancelAnimationFrame(raf); clearTimeout(slow); st = null;
    if (!el) return;
    el.remove(); el = null;
    inerted.forEach(function (n) { n.inert = false; }); inerted = [];
    document.documentElement.style.overflow = '';
  }
  function close(cb) {
    if (el && !st.closing) {
      var s = st; s.closing = true; el.classList.remove('on');
      setTimeout(function () { if (st === s) { remove(); if (typeof cb === 'function') cb(); } }, 250);
    }
  }

  function start(o) {
    o = o || {};
    remove();
    st = { mode: 'wait', ph: 0, t0: performance.now(), result: null };
    build(o.bg || '#14110f');
    $.ok.style.visibility = 'hidden'; fill(0, 0);
    el.offsetWidth; el.classList.add('on');
    say(o.title || 'Memproses pembayaran', o.note || 'Mohon jangan tutup halaman ini.');
    slow = setTimeout(function () {
      if (st && st.mode === 'wait') $.p.textContent = o.slowNote || 'Masih menunggu konfirmasi. Mohon jangan membayar dua kali.';
    }, o.slowAfter || 15000);
    raf = requestAnimationFrame(tick);
  }
  function settle(ok, o) {
    if (!st) start();
    if (st.result) return;          // hasil pertama yang dipakai
    st.result = Object.assign({}, o, { ok: ok });
  }

  // Tombol Back setelah redirect: jangan tampilkan layar merah yang tersisa
  addEventListener('pageshow', function (e) { if (e.persisted) remove(); });

  window.FormaPayment = {
    start: start,
    success: function (o) { settle(true, o); },
    fail: function (o) { settle(false, o); },
    close: function () { close(); }
  };
})();
