import { useEffect, useRef, useState } from 'react';
import { SECURE_HINT, describe, gap, loadFaces, look, snap } from './face.js';

const FRONT = 0.12; // batas wajah masih dianggap lurus ke depan
const SHOTS = 3; // jumlah gambar yang harus cocok satu sama lain
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

/** Kamera: cukup menghadap ke depan sampai beberapa gambar terbaca. Tidak membedakan orang sungguhan dari foto; foto absennya diperiksa admin. */
export default function FaceScan({ onDone }) {
  const video = useRef(), done = useRef(onDone);
  const [shots, setShots] = useState(0);
  const [hint, setHint] = useState('Menyiapkan kamera…');
  const [error, setError] = useState('');
  done.current = onDone;
  useEffect(() => {
    let live = true, stream;
    const faces = [];
    let photo, good = 0;
    (async () => {
      if (!window.isSecureContext || !navigator.mediaDevices) throw new Error(SECURE_HINT);
      const opened = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } } }).catch((e) => { throw new Error(e.name === 'NotAllowedError' ? 'Izin kamera ditolak. Izinkan kamera untuk halaman ini di pengaturan browser.' : 'Kamera tidak bisa dibuka. Pastikan tidak sedang dipakai aplikasi lain.'); });
      if (!live) return opened.getTracks().forEach((t) => t.stop());
      stream = opened;
      const v = video.current;
      v.srcObject = stream; await v.play();
      setHint('Memuat pengenal wajah…');
      const f = await loadFaces().catch(() => { throw new Error('Pengenal wajah gagal dimuat. Periksa jaringan lalu coba lagi.'); });
      if (live) setHint('');
      while (live) {
        const all = await look(f, v), x = all[0];
        if (!live) return;
        if (all.length !== 1 || x.size < 0.16) {
          good = 0; setHint(all.length > 1 ? 'Hanya satu orang di depan kamera.' : x ? 'Dekatkan wajah ke kamera.' : 'Wajah belum terlihat. Cari tempat yang terang dan mundur sedikit.');
        } else if (Math.abs(x.turn - 0.5) > FRONT) {
          good = 0; setHint('Hadapkan wajah lurus ke kamera.');
        } else {
          setHint('Tahan sebentar.');
          if (++good >= 2) {
            const d = await describe(f, v);
            if (!live) return;
            if (!d) good = 0;
            else {
              if (faces.length && gap(d, faces[0]) > 0.5) { faces.length = 0; photo = null; }
              faces.push(d); photo ??= snap(v); setShots(faces.length);
              if (faces.length >= SHOTS) { setHint(''); return done.current({ faces, photo }); }
            }
          }
        }
        await wait(80);
      }
    })().catch((e) => live && setError(e.message));
    return () => { live = false; stream?.getTracks().forEach((t) => t.stop()); };
  }, []);
  return (
    <div className="scan">
      <div className="scan-view"><video ref={video} muted playsInline aria-label="Camera" />{!error && shots < SHOTS && <i aria-hidden="true" />}</div>
      <div className="scan-side">
        <h2>Look at the camera</h2>
        <div className="scan-bar" role="progressbar" aria-label="Face scan" aria-valuemin={0} aria-valuemax={SHOTS} aria-valuenow={shots}>{Array.from({ length: SHOTS }, (_, n) => <span key={n} data-ok={n < shots || undefined} />)}</div>
        {error ? <p className="err" role="alert">{error}</p> : <p className="muted" role="status">{hint}</p>}
      </div>
    </div>
  );
}
