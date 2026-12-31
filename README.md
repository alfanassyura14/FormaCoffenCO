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

`pos:install` membuat database `pos_cafe`, tabel, dan data awal. Aman dijalankan ulang: data yang sudah ada tidak disentuh.

## Perintah

| Perintah | Fungsi |
| --- | --- |
| `php artisan serve` | Menjalankan aplikasi di http://localhost:8000 |
| `php artisan pos:demo` | Mencoba aplikasi dengan data contoh 30 hari (database `pos_cafe_demo`, dibuat ulang setiap dijalankan) |
| `php artisan pos:demo --utama` | Mengisi database utama dengan data contoh sementara (hanya kalau belum ada transaksi) |
| `php artisan pos:hapus-demo` | Menghapus semua transaksi, purchase order, shift, dan akun contoh dari database utama, setelah mencadangkannya. Menu, varian, supplier, setelan, dan akun asli tetap ada |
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

Saat pertama dibuka, aplikasi meminta Anda membuat akun admin. Pengguna lain ditambahkan, diubah, dan dihapus dari halaman Users. Riwayat shift pengguna yang dihapus tetap ada di laporan.

- Kasir: menu yang dipilihkan admin di Users > Edit > Menu access. Bawaannya Cashier dan Barista. Setelah masuk langsung ke menu pertamanya.
- Admin: semua halaman. Hanya admin yang bisa membuka Users. Setelah masuk langsung ke Dashboard.

Akun demo ditampilkan di halaman masuk saat menjalankan `php artisan pos:demo`. Aplikasi hanya bisa dibuka dari komputer ini.

## Shift kasir

Kasir membuka shift dengan menghitung modal awal di laci, dan menutupnya dengan menghitung uang lagi. Pembayaran hanya bisa diterima dalam shift milik kasir yang sedang masuk. Satu laci hanya punya satu shift yang buka; admin bisa menutup shift kasir lain.

- Uang seharusnya = modal awal + semua uang masuk akun Kas - semua uang keluar akun Kas selama shift, termasuk belanja, pengembalian, dan pindah dana.
- QRIS, Kartu, dan Transfer dicocokkan sendiri-sendiri: penjualan dikurangi pengembalian selama shift, dibandingkan dengan total di aplikasi QRIS, mesin EDC, dan mutasi rekening.
- Kasir baru melihat angka seharusnya setelah shift ditutup. Kalau tidak cocok, catatan wajib diisi.
- Selisih tunai tercatat otomatis sebagai "Cash difference", jadi saldo Kas mengikuti uang yang dihitung. Selisih nontunai hanya tampil di laporan shift dan tidak mengubah saldo Bank.
- Riwayat dan jumlah selisih per kasir ada di Reports > Shifts.

## Varian dan tambahan

Dibuat dari Menu > Variants. Satu grup (misalnya Ukuran) bisa dipakai banyak menu. Tiap pilihan punya tambahan harga dan takaran bahan yang ditambahkan ke resep menu; takaran minus mengurangi.

## Purchase order dan supplier

Daftar nama dan nomor telepon supplier ada di Master Data > Suppliers. Pesanan ke supplier dibuat di Inventory > Purchase Order.

- PO berstatus Ordered belum mengubah stok dan kas, dan masih bisa diubah atau dibatalkan.
- Receive goods: jumlah dan harga boleh disesuaikan dengan nota. Stok bertambah dan uangnya keluar dari Kas atau Bank saat itu juga.
- Penerimaan bisa dibatalkan selama stok bahannya belum berubah lagi dan shift yang membayarnya belum ditutup.

## Gambar menu

Ilustrasi bawaan ada di `public/menu`. Foto yang diunggah dari halaman Menu tersimpan di database, jadi ikut tercadangkan.
