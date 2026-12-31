/** [alamat, nama, kelompok, keterangan]. Tiga yang pertama tampil di menu bawah HP. Daftar yang sama ada di app/Models/User.php. */
export const MENUS = [
  ['kasir', 'Cashier', 'Operations', 'Terima pesanan, bayar, dan shift'],
  ['barista', 'Barista', 'Operations', 'Antrean pesanan yang dibuat'],
  ['dashboard', 'Dashboard', 'Overview', 'Penjualan dan saldo hari ini'],
  ['refund', 'Refunds', 'Operations', 'Ajukan refund, disetujui admin'],
  ['laporan', 'Reports', 'Overview', 'Kas, penjualan, dan shift'],
  ['absen', 'Attendance', 'Team', 'Absen dengan wajah dan GPS'],
  ['jadwal', 'Schedule', 'Team', 'Lihat jadwal kerja dan libur'],
  ['cuti', 'Leave', 'Team', 'Ajukan izin dan cuti'],
  ['stok', 'Stock', 'Inventory', 'Bahan, belanja, dan opname'],
  ['po', 'Purchase Order', 'Inventory', 'Pesan dan terima barang'],
  ['menu', 'Menu', 'Master Data', 'Harga, resep, dan varian'],
  ['supplier', 'Suppliers', 'Master Data', 'Nama dan nomor telepon'],
  ['pengguna', 'Users', 'System', 'Akun dan akses menu'],
  ['setelan', 'Settings', 'System', 'Pajak, struk, WiFi, dan lokasi'],
];
/** Mengelola akun hanya untuk admin, supaya tidak ada yang bisa menaikkan haknya sendiri. */
export const GRANTABLE = MENUS.filter(([k]) => k !== 'pengguna');
/** Akses awal akun kasir baru, sama dengan di app/Models/User.php. */
export const DEFAULTS = ['kasir', 'barista', 'refund', 'absen', 'jadwal', 'cuti'];
/** [[kelompok, [menu, ...]], ...] sesuai urutan. */
export const grouped = (list) => [...Map.groupBy(list, (m) => m[2])];
