/** Pengenal wajah. Semuanya dihitung di perangkat ini; pustaka dan modelnya (sekitar 8 MB) baru dimuat saat kamera dipakai. */
let ready;
export function loadFaces() {
  ready ??= (async () => {
    const f = await import('@vladmandic/face-api/dist/face-api.esm.js');
    await f.tf.ready();
    await Promise.all([f.nets.tinyFaceDetector, f.nets.faceLandmark68Net, f.nets.faceRecognitionNet].map((n) => n.loadFromUri('/face')));
    return f;
  })().catch((e) => { ready = null; throw e; });
  return ready;
}

/** Semua wajah di gambar. turn = letak ujung hidung di antara tepi wajah: 0,5 lurus ke depan, menjauh dari itu berarti menoleh. */
export async function look(f, video) {
  const found = await f.detectAllFaces(video, new f.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 })).withFaceLandmarks();
  return found.map((r) => {
    const p = r.landmarks.positions, b = r.detection.box;
    return { raw: r, size: b.width / video.videoWidth, turn: (p[30].x - p[0].x) / (p[16].x - p[0].x) };
  });
}

/** 128 angka ciri wajah dari satu gambar. */
export async function describe(f, video) {
  const r = await f.detectAllFaces(video, new f.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.5 })).withFaceLandmarks().withFaceDescriptors();
  return r.length === 1 ? Array.from(r[0].descriptor) : null;
}
export const gap = (a, b) => Math.hypot(...a.map((x, i) => x - b[i]));

/** Foto kecil untuk bukti absen. */
export function snap(video) {
  const c = document.createElement('canvas'), w = 320;
  c.width = w; c.height = Math.round((w * video.videoHeight) / video.videoWidth);
  c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
  return c.toDataURL('image/jpeg', 0.7);
}

/** Browser hanya mengizinkan kamera dan GPS di alamat HTTPS atau localhost. */
export const SECURE_HINT = 'Kamera dan GPS hanya bisa dipakai kalau aplikasi dibuka lewat alamat HTTPS. Hubungi admin.';

/** Lokasi paling teliti dalam 15 detik, atau lebih cepat kalau sudah cukup teliti. */
export function locate() {
  return new Promise((resolve, reject) => {
    if (!window.isSecureContext || !navigator.geolocation) return reject(new Error(SECURE_HINT));
    let best = null;
    const end = (e) => { clearTimeout(t); navigator.geolocation.clearWatch(w); best ? resolve(best) : reject(new Error(e?.code === 1 ? 'Izin lokasi ditolak. Izinkan lokasi untuk halaman ini di pengaturan browser.' : 'Lokasi tidak ditemukan. Nyalakan GPS lalu coba lagi.')); };
    const t = setTimeout(end, 15000);
    const w = navigator.geolocation.watchPosition(({ coords: c }) => { if (!best || c.accuracy < best.accuracy) best = { lat: c.latitude, lng: c.longitude, accuracy: c.accuracy }; if (best.accuracy <= 30) end(); }, (e) => { if (e.code === 1) end(e); }, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
  });
}
