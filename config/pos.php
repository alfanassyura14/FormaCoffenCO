<?php

return [
    // Diaktifkan oleh `php artisan pos:demo`. Memakai database terpisah (akhiran _demo).
    'demo' => (bool) env('POS_DEMO', false),

    // Akun khusus demo, ditampilkan di halaman masuk. Data asli memakai akun yang dibuat sendiri.
    'demo_users' => [
        ['username' => 'admin', 'password' => 'demo-admin', 'name' => 'Admin', 'role' => 'admin'],
        ['username' => 'kasir', 'password' => 'demo-kasir', 'name' => 'Kasir', 'role' => 'kasir'],
    ],

    // Isi lokasi lengkap kalau mysqldump tidak ada di PATH.
    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
];
