# POS Cafe

Aplikasi kasir kafe. Server memakai Laravel (PHP), tampilan memakai React, data disimpan di MySQL.

## Memasang

Butuh PHP 8.4 ke atas, Composer, Node.js, dan MySQL 8 ke atas (Laragon sudah cukup).

1. Salin `.env.example` menjadi `.env`, lalu isi `DB_USERNAME` dan `DB_PASSWORD`.
2. Jalankan:

```
composer install
php artisan key:generate
php artisan pos:install
npm install
npm run build
```

`pos:install` membuat database `pos_cafe`, tabel, dan data awal, lalu menanyakan akun admin pertama. Aman dijalankan ulang: data yang sudah ada tidak disentuh.

## Perintah

| Perintah | Fungsi |
| --- | --- |
| `php artisan serve` | Menjalankan aplikasi di http://localhost:8000 |
| `php artisan pos:demo` | Mencoba aplikasi dengan data contoh 30 hari (database `pos_cafe_demo`, dibuat ulang setiap dijalankan) |
| `php artisan pos:demo --utama` | Mengisi database utama dengan data contoh sementara (hanya kalau belum ada transaksi) |
| `php artisan pos:hapus-demo` | Menghapus semua transaksi, purchase order, shift, dan akun contoh dari database utama, setelah mencadangkannya. Menu, varian, supplier, setelan, dan akun asli tetap ada |
| `php artisan pos:buat-admin` | Membuat akun admin |
| `php artisan pos:backup` | Menyalin data asli ke folder `backup` |
| `php artisan pos:reset-password` | Mengganti password kalau admin lupa |
| `php artisan test` | Menguji perhitungan kasir, stok, dan laporan (database `pos_cafe_test`) |
| `npm run build` | Membangun ulang tampilan setelah `resources/js` atau `resources/css` diubah |
| `npm run dev` | Tampilan langsung berubah saat diedit (jalankan bersama `php artisan serve`) |

Ganti port: tambahkan `--port=8001` pada `serve` atau `pos:demo`. Kalau `mysqldump` tidak ditemukan saat mencadangkan, isi `MYSQLDUMP_PATH` di `.env`.

## Susunan kode

| Folder | Isi |
| --- | --- |
| `app/Services` | Semua aturan: kasir, shift, stok, keuangan, laporan, akun |
| `app/Http/Controllers`, `routes/api.php` | Alamat API |
| `database/migrations`, `database/seeders` | Tabel dan data awal |
| `resources/js`, `resources/css` | Tampilan React |
| `tests/Feature` | Tes |

## Bahasa

Judul, tombol, label, dan pesan memakai bahasa Inggris; kalimat keterangan memakai bahasa Indonesia. Nilai di database (misalnya cara bayar `Tunai`) tidak diterjemahkan, hanya ditampilkan lewat `tr()` di `resources/js/lib.js`.

## Akun

Tidak ada pendaftaran di aplikasi. Akun admin pertama dibuat dari server dengan `php artisan pos:buat-admin` (ditanyakan juga oleh `pos:install`). Pengguna lain ditambahkan, diubah, dan dihapus dari halaman Users. Riwayat shift pengguna yang dihapus tetap ada di laporan.

- Cashier, Barista, Head Bar, Kitchen, dan Purchasing: menu yang dipilihkan admin di Users > Edit > Menu access. Bawaannya sama untuk semua: Cashier, Barista, Refunds, Dashboard, menu Inventory, dan menu Team. Setelah masuk langsung ke menu pertamanya.
- Admin: semua halaman. Hanya admin yang bisa membuka Users. Setelah masuk langsung ke Dashboard.

Akun demo ditampilkan di halaman masuk saat menjalankan `php artisan pos:demo`. Aplikasi hanya bisa dibuka dari komputer ini.

## Memasang di hosting

1. Arahkan domain ke folder `public`, dan pakai HTTPS. Kamera dan lokasi untuk absen hanya jalan lewat HTTPS.
2. Jalankan `npm run build` di komputer sendiri, lalu unggah `public/build` bersama kodenya. Jangan unggah `node_modules`, `tests`, `backup`, `.git`, dan `bootstrap/cache/*.php`.
3. Di `.env` hosting: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` sesuai domain, dan `SESSION_SECURE_COOKIE=true`.
4. Jalankan `composer install --no-dev --optimize-autoloader`, `php artisan pos:install`, lalu `php artisan optimize`. Ulangi `php artisan optimize` setiap kode atau `.env` berubah.
5. Nyalakan OPcache di pengaturan PHP.

Tanpa SSH: buat akun adminnya di komputer sendiri, lalu impor databasenya ke hosting. Unggah `vendor` hasil perintah Composer di atas.

Kompresi dan cache berkas sudah diatur di `public/.htaccess` (Apache dan LiteSpeed). Nginx perlu pengaturan yang sama di konfigurasinya sendiri.

## Shift kasir

Kasir membuka shift dengan menghitung modal awal di laci, dan menutupnya dengan menghitung uang lagi. Pembayaran hanya bisa diterima dalam shift milik kasir yang sedang masuk. Satu laci hanya punya satu shift yang buka; admin bisa menutup shift kasir lain.

- Uang seharusnya = modal awal + semua uang masuk akun Kas - semua uang keluar akun Kas selama shift, termasuk belanja, pengembalian, dan pindah dana. Belanja bahan yang dibayar dari Bank tidak ditampilkan dan tidak dihitung.
- QRIS dan Kartu dicocokkan sendiri-sendiri: penjualan dikurangi pengembalian selama shift, dibandingkan dengan total di aplikasi QRIS dan mesin EDC.
- Saat menutup shift, kasir melihat total transaksi per cara bayar dan uang yang seharusnya ada. Kalau ada yang kurang atau lebih, alasannya wajib diisi.
- Selisih tunai tercatat otomatis sebagai "Cash difference", jadi saldo Kas mengikuti uang yang dihitung. Selisih nontunai hanya tampil di laporan shift dan tidak mengubah saldo Bank.
- Riwayat dan jumlah selisih per kasir ada di Reports > Shifts.

## Varian dan tambahan

Dibuat dari Menu > Variants. Satu grup (misalnya Ukuran) bisa dipakai banyak menu. Tiap pilihan punya tambahan harga dan takaran bahan yang ditambahkan ke resep menu; takaran minus mengurangi.

## Purchase order dan supplier

Daftar nama dan nomor telepon supplier ada di Master Data > Suppliers. Pesanan ke supplier dibuat di Inventory > Purchase Order.

- PO berstatus Ordered belum mengubah stok dan kas, dan masih bisa diubah atau dibatalkan.
- Receive goods: jumlah dan harga boleh disesuaikan dengan nota. Stok bertambah dan uangnya keluar dari Kas atau Bank saat itu juga.
- Penerimaan bisa dibatalkan selama stok bahannya belum berubah lagi dan shift yang membayarnya belum ditutup.

## Unduh laporan

Tombol Download CSV di Reports mengunduh isi tab yang sedang dibuka (Cash book, Sales, atau Shifts), sesuai tanggal dan pencarian yang dipilih. Pemisah kolomnya koma. Kalau Excel menampilkan semuanya di satu kolom, buka lewat Data > From Text/CSV.

## Absen, jadwal, dan cuti

- Kamera dan GPS hanya diizinkan browser di alamat HTTPS atau `localhost`. Lewat `http://192.168.x.x` absen tidak bisa dipakai.
- Persiapan: isi lokasi kafe di Settings, lalu daftarkan wajah tiap karyawan di Attendance > Faces.
- Wajah dikenali di perangkat dengan face-api (MIT, model di `public/face`). Yang dikirim ke server hanya ciri wajah, satu foto kecil, dan lokasi. Foto dihapus setelah 90 hari, dan ciri wajah ikut terhapus bersama akunnya.
- Server mencocokkan wajah (batas 0,5), jarak ke kafe, dan ketelitian GPS (paling meleset 150 m).
- Jadwal hanya bisa diubah admin: atur jam tiap shift lewat Schedule > Shift hours, pilih shift atau Libur, lalu ketuk harinya. Jam yang diubah berlaku untuk jadwal hari ini dan seterusnya. Cuti yang disetujui tampil sebagai Leave di jadwal.
- Pengajuan cuti bisa dilampiri sampai 3 foto atau PDF, total 5 MB (foto dikecilkan dulu di perangkat). Lampiran tersimpan di database dan hanya bisa dibuka pengaju dan admin. Batas `post_max_size` PHP di hosting minimal 8 MB.

## Refund

- Kasir mengajukan dari menu Refunds: cari nomor struk, isi alasan, dan pilih apakah pesanannya sudah dibuat. Refund selalu untuk satu transaksi penuh.
- Daftarnya menampilkan pengajuan sesuai tanggal yang dipilih (bawaannya hari ini), dan yang masih Pending selalu ikut. Download CSV mengikuti status dan pencarian yang dipilih, dan hanya berisi yang diajukan di tanggal itu.
- Kas, stok, dan laporan baru berubah setelah admin menekan Approve. Refund yang diajukan admin langsung disetujui.
- Bahan pesanan yang sudah dibuat tidak dikembalikan ke stok dan tetap dihitung sebagai biaya.
- Uangnya dikembalikan sendiri ke tamu; aplikasi hanya mencatat.

## Import menu, bahan, dan akun

- Tombol Import ada di halaman Menu, Stock, dan Users (khusus admin). Unduh template Excel-nya (dropdown berisi kategori, bahan, dan varian yang ada saat itu), isi, lalu unggah. CSV dengan kolom yang sama juga diterima. Isinya diperiksa dan ditampilkan dulu sebelum disimpan.
- Import bahan dulu, baru menu, karena resep mencari bahan berdasarkan namanya. Kategori yang belum ada dibuat otomatis.
- Resep ditulis satu baris satu bahan: baris tanpa nama menu melanjutkan menu di atasnya, jadi filenya jangan diurutkan.
- Akun: paling banyak 100 per file, selain admin mendapat akses menu bawaan. Filenya berisi password, jadi hapus setelah diimport.
- Hanya menambah: nama (untuk akun: username) yang sudah ada dilewati. Kalau ada satu baris yang salah, tidak ada yang disimpan.

## Gambar menu

Ilustrasi bawaan ada di `public/menu`. Foto yang diunggah dari halaman Menu tersimpan di database, jadi ikut tercadangkan.
