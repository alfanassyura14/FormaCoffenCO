/** [alamat, nama, kelompok, keterangan]. Tiga yang pertama tampil di menu bawah HP. Daftar yang sama ada di app/Models/User.php. */
export const MENUS = [
  ['kasir', 'Cashier', 'Operations', 'Terima pesanan, bayar, dan shift'],
  ['barista', 'Barista', 'Operations', 'Antrean pesanan yang dibuat'],
  ['dashboard', 'Dashboard', 'Overview', 'Penjualan dan saldo hari ini'],
  ['laporan', 'Reports', 'Overview', 'Kas, keuangan, dan batalkan transaksi'],
  ['stok', 'Stock', 'Inventory', 'Bahan, belanja, dan opname'],
  ['po', 'Purchase Order', 'Inventory', 'Pesan dan terima barang'],
  ['menu', 'Menu', 'Master Data', 'Harga, resep, dan varian'],
  ['supplier', 'Suppliers', 'Master Data', 'Nama dan nomor telepon'],
  ['pengguna', 'Users', 'System', 'Akun dan akses menu'],
  ['setelan', 'Settings', 'System', 'Pajak, struk, dan WiFi'],
];
/** Mengelola akun hanya untuk admin, supaya tidak ada yang bisa menaikkan haknya sendiri. */
export const GRANTABLE = MENUS.filter(([k]) => k !== 'pengguna');
/** [[kelompok, [menu, ...]], ...] sesuai urutan. */
export const grouped = (list) => [...Map.groupBy(list, (m) => m[2])];
