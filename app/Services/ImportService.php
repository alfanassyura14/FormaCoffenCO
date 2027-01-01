<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\User;
use App\Support\Excel;
use App\Support\Input;
use Closure;
use Illuminate\Support\Facades\Hash;

/**
 * Tambah banyak menu, bahan, atau akun dari Excel atau CSV. Diperiksa dulu tanpa menyimpan, lalu disimpan semua atau tidak sama sekali.
 * Nama yang sudah ada dilewati, jadi file yang sama aman diunggah dua kali.
 */
class ImportService extends Service
{
    /** Judul kolom di template. Keterangannya ada di resources/js/pages/Impor.jsx. */
    public const MENU = ['name' => 'Item name', 'category' => 'Category', 'price' => 'Selling price', 'station' => 'Made at', 'ingredient' => 'Ingredient', 'amount' => 'Amount', 'group' => 'Variants'];

    public const INGREDIENT = ['name' => 'Ingredient name', 'unit' => 'Unit', 'min_qty' => 'Minimum stock', 'qty' => 'Opening stock', 'cost' => 'Cost per unit'];

    public const USER = ['name' => 'Name', 'username' => 'Username', 'password' => 'Password', 'role' => 'Role'];

    private const MAX_ROWS = 1000;

    /** Mengacak password sengaja lambat, sekitar seperempat detik per akun. */
    private const MAX_USERS = 100;

    private const MAX_BYTES = 1024 * 1024;

    public function __construct(private MenuService $menu, private StockService $stock, private UserService $users) {}

    public function ingredients(string $file, bool $save): array
    {
        $items = array_map(fn ($line, $r) => [$line => $r], array_keys($lines = $this->lines($file, self::INGREDIENT)), $lines);

        return $this->import($items, 'SELECT name FROM ingredients WHERE deleted=0', $save, function ($rows) {
            $r = reset($rows);

            return [
                'name' => Input::text($r['name'], 'Ingredient name', required: true, max: 80),
                'unit' => Input::text($r['unit'], 'Unit', required: true, max: 20),
                'min_qty' => Input::num(self::decimal($r['min_qty'], 'Minimum stock'), 'Minimum stock'),
                'qty' => Input::num(self::decimal($r['qty'], 'Opening stock'), 'Opening stock'),
                'cost' => Input::num(self::decimal($r['cost'], 'Cost per unit'), 'Cost per unit'),
            ];
        }, fn ($v) => $this->stock->save(null, $v));
    }

    public function menu(string $file, bool $save): array
    {
        $ingredients = self::byName($this->all('SELECT id, name, unit FROM ingredients WHERE deleted=0'));
        $groups = self::byName($this->all('SELECT id, name FROM option_groups'));
        // Dicari lewat database, supaya huruf besar dan aksen dianggap sama persis seperti aturan nama unik kategori.
        $category = fn (string $name) => $this->get('SELECT id FROM categories WHERE name=?', $name)['id'] ?? null;

        return $this->import(self::group($this->lines($file, self::MENU)), 'SELECT name FROM menu_items WHERE deleted=0', $save, function ($rows) use ($ingredients, $groups, $category) {
            [$first, $r] = [array_key_first($rows), reset($rows)];
            $name = Input::text($r['name'], 'Item name', required: true, max: 80);
            $cat = Input::text($r['category'], 'Category', required: true, max: 40);
            $v = [
                'name' => $name, 'category' => $cat, 'new_category' => ! $category($cat), 'price' => self::price($r['price']),
                'station' => ['bar' => 'bar', 'kitchen' => 'dapur', 'dapur' => 'dapur'][self::key($r['station'])] ?? $this->fail('Made at must be Bar or Kitchen'),
                'recipe' => [], 'groups' => [],
            ];
            foreach ($rows as $line => $r) {
                try {
                    if ($r['ingredient'] !== '') {
                        $i = self::pick($ingredients, $r['ingredient'], 'Ingredient');
                        if (isset($v['recipe'][$i['id']])) {
                            $this->fail("{$i['name']} is used twice in the recipe");
                        }
                        $qty = $r['amount'] === '' ? $this->fail("Amount of {$i['name']} is required") : Input::num(self::decimal($r['amount'], "Amount of {$i['name']}"), "Amount of {$i['name']}", 0.001);
                        $v['recipe'][$i['id']] = ['ingredient_id' => $i['id'], 'qty' => $qty, 'name' => $i['name'], 'unit' => $i['unit']];
                    } elseif ($r['amount'] !== '') {
                        $this->fail('The amount has no ingredient');
                    }
                    if ($r['group'] !== '') {
                        $v['groups'][] = self::pick($groups, $r['group'], 'Variant')['id'];
                    }
                } catch (UserError $e) {
                    throw $line === $first ? $e : new UserError("Row $line: {$e->getMessage()}");
                }
            }

            return [...$v, 'recipe' => array_values($v['recipe'])];
        }, function ($v) use ($category) {
            $id = $category($v['category']);
            if (! $id) {
                $this->menu->saveCategory(null, ['name' => $v['category']]);
                $id = $category($v['category']);
            }
            $this->menu->save(null, [...$v, 'category_id' => $id, 'active' => true, 'art' => $v['station'] === 'bar' ? 'minuman' : 'makanan']);
        });
    }

    /** Akun baru selain admin mendapat akses menu bawaan. Username yang sudah dipakai dilewati, jadi akun lama tidak berubah. */
    public function users(string $file, bool $save): array
    {
        $items = array_map(fn ($line, $r) => [$line => $r], array_keys($lines = $this->lines($file, self::USER, self::MAX_USERS)), $lines);
        $hashes = [];
        $roles = ['kasir' => 'kasir'];
        foreach (User::ROLES as $role => $label) {
            $roles[self::key($label)] = $role;
        }
        $run = fn (bool $save) => $this->import($items, 'SELECT username AS name FROM users WHERE deleted=0', $save, function ($rows) use ($roles) {
            $r = reset($rows);

            return [
                'line' => array_key_first($rows), 'name' => Input::text($r['name'], 'Name', required: true, max: 60), 'username' => UserService::username($r['username']),
                'password' => UserService::password($r['password']),
                'role' => $roles[self::key($r['role'])] ?? $this->fail('Role must be '.implode(', ', User::ROLES)),
            ];
        }, function ($v) use (&$hashes) {
            $this->users->save(null, [...$v, 'password' => $hashes[$v['line']] ?? $v['password']]);
        }, 'username');
        $result = $run(false);
        if ($save && ! $result['errors']) {
            // Diacak sebelum kunci data dipegang, supaya kasir yang sedang menerima pembayaran tidak ikut menunggu.
            if (function_exists('set_time_limit')) {
                set_time_limit(120);
            }
            foreach ($result['rows'] as $r) {
                if ($r['status'] === 'new') {
                    $hashes[$r['line']] = Hash::make($r['value']['password']);
                }
            }
        }
        $result = $save ? $run(true) : $result;
        foreach ($result['rows'] as &$r) {
            unset($r['value']['password']);
        }

        return $result;
    }

    /** Template Excel dengan dropdown berisi data yang ada sekarang. */
    public function template(string $kind): string
    {
        $names = fn (string $sql) => array_column($this->all($sql), 'name');
        if ($kind === 'ingredients') {
            return Excel::template([
                'Ingredient name' => ['width' => 30], 'Unit' => ['width' => 12], 'Minimum stock' => ['width' => 16], 'Opening stock' => ['width' => 16], 'Cost per unit' => ['width' => 16],
            ], [['CONTOH Biji kopi', 'g', 500, 2000, 180], ['CONTOH Telur', 'butir', 10, 30, 2000]], ['Unit' => ['g', 'ml', 'pcs', 'buah', 'butir', 'lembar']], self::MAX_ROWS);
        }
        if ($kind === 'users') {
            return Excel::template([
                'Name' => ['width' => 28], 'Username' => ['width' => 20, 'text' => true], 'Password' => ['width' => 20, 'text' => true], 'Role' => ['width' => 14, 'strict' => true],
            ], [['CONTOH Dina Putri', 'dina', 'minimal-8-huruf', 'Cashier'], ['CONTOH Budi', 'budi', 'minimal-8-huruf', 'Barista']], ['Role' => array_values(User::ROLES)], self::MAX_USERS);
        }
        $ingredients = $this->all('SELECT name, unit FROM ingredients WHERE deleted=0 ORDER BY name');

        return Excel::template([
            'Item name' => ['width' => 30], 'Category' => ['width' => 18], 'Selling price' => ['width' => 14, 'money' => true], 'Made at' => ['width' => 12, 'strict' => true],
            'Ingredient' => ['width' => 26, 'strict' => true], 'Amount' => ['width' => 12], 'Variants' => ['width' => 20, 'strict' => true],
        ], [
            ['CONTOH Es Kopi Susu', 'Kopi', 18000, 'Bar', 'Biji kopi', 18, ''], ['', '', '', '', 'Susu UHT', 120, ''], ['', '', '', '', 'Gula aren', 20, ''],
            ['CONTOH Roti Bakar', 'Makanan', 15000, 'Kitchen', '', '', ''],
        ], [
            'Category' => $names('SELECT name FROM categories ORDER BY sort, id'), 'Made at' => ['Bar', 'Kitchen'], 'Ingredient' => array_column($ingredients, 'name'),
            'Unit' => array_column($ingredients, 'unit'), 'Variants' => $names('SELECT name FROM option_groups ORDER BY name'),
        ], self::MAX_ROWS);
    }

    /**
     * Baris tanpa nama menu melanjutkan menu di atasnya; begitu juga baris yang mengulang nama dan isi yang sama.
     *
     * @return list<array<int, array<string, string>>>
     */
    private static function group(array $lines): array
    {
        $items = [];
        $head = null;
        foreach ($lines as $line => $r) {
            $own = array_map(self::key(...), [$r['name'], $r['category'], $r['price'], $r['station']]);
            $rest = implode('', array_slice($own, 1));
            if ($head && (implode('', $own) === '' || $own[0] === $head[0] && ($rest === '' || $own === $head))) {
                $items[array_key_last($items)][$line] = $r;
            } else {
                $items[] = [$line => $r];
                $head = $own;
            }
        }

        return $items;
    }

    /** @return array{rows: list<array>, added: int, skipped: int, errors: int, saved: bool} */
    private function import(array $items, string $existing, bool $save, Closure $read, Closure $add, string $by = 'name'): array
    {
        return $this->tx(function () use ($items, $existing, $save, $read, $add, $by) {
            $known = array_fill_keys(array_map(fn ($r) => self::key($r['name']), $this->all($existing)), true);
            [$seen, $rows] = [[], []];
            foreach ($items as $lines) {
                [$line, $cells] = [array_key_first($lines), reset($lines)];
                $key = self::key($cells[$by]);
                $row = ['line' => $line, 'name' => $cells['name'], 'message' => ''];
                try {
                    if (str_starts_with(self::key($cells['name']), 'contoh ')) {
                        $row = [...$row, 'status' => 'skip', 'message' => 'Example row'];
                    } elseif (isset($known[$key])) {
                        $row = [...$row, 'status' => 'skip', 'message' => 'Already exists'];
                    } else {
                        $row = [...$row, 'status' => 'new', 'value' => $read($lines)];
                        if (isset($seen[$key])) {
                            $this->fail("Same $by as row {$seen[$key]}");
                        }
                        $seen[$key] = $line;
                    }
                } catch (UserError $e) {
                    $row = ['line' => $line, 'name' => $cells['name'], 'status' => 'error', 'message' => $e->getMessage()];
                }
                $rows[] = $row;
            }
            $count = array_count_values(array_column($rows, 'status')) + ['new' => 0, 'skip' => 0, 'error' => 0];
            if ($save) {
                if ($count['error']) {
                    $this->fail("Row {$this->firstError($rows)}", 409);
                }
                foreach ($rows as $r) {
                    if ($r['status'] === 'new') {
                        $add($r['value']);
                    }
                }
            }

            return ['rows' => $rows, 'added' => $count['new'], 'skipped' => $count['skip'], 'errors' => $count['error'], 'saved' => $save];
        });
    }

    private function firstError(array $rows): string
    {
        $r = array_find($rows, fn ($r) => $r['status'] === 'error');

        return "{$r['line']}: {$r['message']}";
    }

    /** @return array<int, array<string, string>> nomor baris di Excel => isi tiap kolom */
    private function lines(string $file, array $columns, int $max = self::MAX_ROWS): array
    {
        if (strlen($file) > self::MAX_BYTES) {
            $this->fail('The file is too large', 413);
        }
        if (str_starts_with($file, "\xD0\xCF\x11\xE0")) {
            $this->fail('This Excel file is too old or has a password. Save it as .xlsx without a password.');
        }
        $at = null;
        $rows = [];
        foreach (str_starts_with($file, "PK\x03\x04") ? Excel::read($file) : self::csv($file) as $n => $cells) {
            $cells = array_map(fn ($c) => mb_trim((string) $c), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($at === null) {
                $titles = array_map(self::key(...), $cells);
                $at = array_map(fn ($title) => array_search(self::key($title), $titles, true), $columns);
                if ($missing = array_intersect_key($columns, array_filter($at, fn ($i) => $i === false))) {
                    $this->fail('The file does not match the template. Missing column: '.implode(', ', $missing));
                }

                continue;
            }
            $row = array_map(fn ($i) => $cells[$i] ?? '', $at);
            if (implode('', $row) !== '') {
                $rows[$n] = $row;
            }
            if (count($rows) > $max) {
                $this->fail("One file can contain at most $max rows");
            }
        }

        return $rows ?: $this->fail('The file has no rows');
    }

    /** @return array<int, list<string|null>> */
    private static function csv(string $csv): array
    {
        // Excel bisa menyimpan CSV sebagai UTF-8, UTF-16, atau Windows-1252.
        $csv = match (true) {
            str_starts_with($csv, "\xFF\xFE") => mb_convert_encoding(substr($csv, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($csv, "\xEF\xBB\xBF") => substr($csv, 3),
            default => $csv,
        };
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        // Pemisah kolom tergantung pengaturan Windows: koma, titik koma, atau tab.
        $head = strtok($csv, "\r\n") ?: '';
        $split = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($head, $d))->first();
        $file = fopen('php://temp', 'r+');
        fwrite($file, str_replace(["\r\n", "\r"], "\n", $csv));
        rewind($file);
        for ($rows = [], $n = 1; ($cells = fgetcsv($file, null, $split, '"', '')) !== false; $n++) {
            $rows[$n] = $cells;
        }

        return $rows;
    }

    private static function key(string $s): string
    {
        return mb_strtolower(mb_trim(preg_replace('/\s+/u', ' ', $s)));
    }

    private static function byName(array $rows): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[self::key($r['name'])][] = $r;
        }

        return $map;
    }

    private static function pick(array $map, string $name, string $label): array
    {
        $found = $map[self::key($name)] ?? [];

        return count($found) === 1 ? $found[0] : throw new UserError($label.' "'.mb_trim($name).'" '.($found ? 'exists more than once' : 'is not in the list yet'));
    }

    /** Rupiah: 18000, 18.000, dan Rp 18,000 semuanya delapan belas ribu. */
    private static function price(string $s): int
    {
        $s = preg_replace('/^rp\.?|\s/iu', '', $s);
        $n = match (1) {
            preg_match('/^\d{1,3}([.,])\d{3}(\1\d{3})*$/', $s) => (int) str_replace(['.', ','], '', $s),
            preg_match('/^\d{1,12}([.,]00?)?$/', $s) => (int) $s,
            default => throw new UserError($s === '' ? 'Selling price is required' : 'Selling price is not valid'),
        };
        // Excel berbahasa Inggris mengubah 18.000 menjadi 18.
        if ($n > 0 && $n < 100) {
            throw new UserError("Selling price Rp$n is too low. Write 18000, not 18.000");
        }

        return $n;
    }

    /** Takaran boleh pecahan. 1.500 bisa berarti 1500 atau 1,5, jadi tidak ditebak. Kosong berarti 0. */
    private static function decimal(string $s, string $label): float
    {
        $s = preg_replace('/^rp\.?|\s/iu', '', $s);
        if (preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/', $s)) {
            throw new UserError("$label \"$s\" is unclear. Write it without a thousands separator");
        }

        return $s === '' ? 0.0 : (preg_match('/^\d{1,12}([.,]\d+)?$/', $s) ? (float) str_replace(',', '.', $s) : throw new UserError("$label is not valid"));
    }
}
