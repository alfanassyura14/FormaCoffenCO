<?php

namespace Database\Seeders;

use App\Support\Input;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Data awal: contoh menu, resep, dan stok. Semuanya bisa diubah dari aplikasi. */
class DatabaseSeeder extends Seeder
{
    /** nama, satuan, stok, minimum, harga per satuan */
    private const INGREDIENTS = [
        ['Biji kopi espresso', 'g', 4000, 1000, 220], ['Susu segar', 'ml', 15000, 4000, 19], ['Gula aren cair', 'ml', 3000, 800, 35],
        ['Bubuk matcha', 'g', 500, 150, 650], ['Sirup pandan', 'ml', 1500, 300, 60], ['Bunga telang', 'g', 200, 40, 400],
        ['Teh hitam', 'g', 800, 150, 120], ['Lemon', 'buah', 40, 10, 3000], ['Bubuk cokelat', 'g', 1500, 300, 140],
        ['Roti tawar', 'lembar', 60, 16, 1500], ['Selai kaya', 'g', 1000, 200, 70], ['Croissant', 'buah', 20, 6, 9500],
        ['Beras', 'g', 10000, 2500, 15], ['Ayam fillet', 'g', 5000, 1200, 55], ['Sambal', 'g', 1500, 400, 45],
        ['Telur', 'butir', 60, 15, 2200], ['Kentang beku', 'g', 4000, 1000, 38], ['Gelas & tutup', 'pcs', 300, 80, 900],
    ];

    /** kategori => [nama, gambar, harga, bagian, resep] */
    private const MENU = [
        'Kopi' => [
            ['Es Kopi Susu Aren', 'es-kopi-susu', 24000, 'bar', ['Biji kopi espresso' => 18, 'Susu segar' => 120, 'Gula aren cair' => 25, 'Gelas & tutup' => 1]],
            ['Americano', 'americano', 22000, 'bar', ['Biji kopi espresso' => 18, 'Gelas & tutup' => 1]],
            ['Cappuccino', 'cappuccino', 27000, 'bar', ['Biji kopi espresso' => 18, 'Susu segar' => 150]],
            ['Kopi Pandan', 'kopi-pandan', 26000, 'bar', ['Biji kopi espresso' => 18, 'Susu segar' => 120, 'Sirup pandan' => 20, 'Gelas & tutup' => 1]],
        ],
        'Non-kopi' => [
            ['Matcha Latte', 'matcha-latte', 30000, 'bar', ['Bubuk matcha' => 8, 'Susu segar' => 180, 'Gelas & tutup' => 1]],
            ['Cokelat Panas', 'cokelat-panas', 26000, 'bar', ['Bubuk cokelat' => 25, 'Susu segar' => 180]],
            ['Teh Lemon', 'teh-lemon', 18000, 'bar', ['Teh hitam' => 4, 'Lemon' => 0.5, 'Gelas & tutup' => 1]],
            ['Teh Telang', 'teh-telang', 21000, 'bar', ['Bunga telang' => 3, 'Lemon' => 0.5, 'Gelas & tutup' => 1]],
        ],
        'Makanan' => [
            ['Nasi Ayam Sambal', 'nasi-ayam', 38000, 'dapur', ['Beras' => 100, 'Ayam fillet' => 130, 'Sambal' => 30]],
            ['Telur Mata Sapi', 'telur', 8000, 'dapur', ['Telur' => 1]],
        ],
        'Camilan' => [
            ['Roti Bakar Kaya', 'roti-bakar', 22000, 'dapur', ['Roti tawar' => 2, 'Selai kaya' => 35]],
            ['Croissant Mentega', 'croissant', 25000, 'dapur', ['Croissant' => 1]],
            ['Kentang Goreng', 'kentang', 23000, 'dapur', ['Kentang beku' => 150]],
        ],
    ];

    public function run(): void
    {
        // Aman dijalankan berulang: data yang sudah ada tidak disentuh.
        if (DB::table('settings')->exists()) {
            return;
        }
        DB::transaction(function () {
            foreach (['name' => 'Pos Cafe', 'address' => '', 'tax_rate' => '10', 'footer' => 'Terima kasih, sampai jumpa lagi!'] as $key => $value) {
                DB::table('settings')->insert(compact('key', 'value'));
            }
            $at = now()->format('Y-m-d\TH:i:s');
            $ids = [];
            foreach (self::INGREDIENTS as [$name, $unit, $qty, $min_qty, $cost]) {
                $value = Input::round($qty * $cost);
                $ids[$name] = DB::table('ingredients')->insertGetId(compact('name', 'unit', 'qty', 'min_qty', 'cost', 'value'));
                DB::table('stock_moves')->insert(['ingredient_id' => $ids[$name], 'type' => 'awal', 'qty' => $qty, 'value' => $value, 'note' => 'Stok awal', 'at' => $at]);
            }
            foreach (array_keys(self::MENU) as $sort => $category) {
                $category_id = DB::table('categories')->insertGetId(['name' => $category, 'sort' => $sort]);
                foreach (self::MENU[$category] as [$name, $art, $price, $station, $recipe]) {
                    $menu = DB::table('menu_items')->insertGetId(compact('name', 'category_id', 'price', 'station', 'art'));
                    foreach ($recipe as $ingredient => $qty) {
                        DB::table('recipes')->insert(['menu_id' => $menu, 'ingredient_id' => $ids[$ingredient], 'qty' => $qty]);
                    }
                }
            }
        });
    }
}
