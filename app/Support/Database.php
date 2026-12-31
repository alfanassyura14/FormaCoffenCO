<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Database
{
    /** Buat database di koneksi aktif kalau belum ada. Database yang sudah ada tidak diubah. */
    public static function ensure(): string
    {
        $key = 'database.connections.'.config('database.default').'.database';
        $name = config($key);
        config([$key => null]);
        DB::purge();
        DB::statement('CREATE DATABASE IF NOT EXISTS `'.str_replace('`', '``', $name).'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        config([$key => $name]);
        DB::purge();

        return $name;
    }
}
