<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Support\Input;
use Closure;

/**
 * Tambah banyak menu atau bahan dari CSV. Diperiksa dulu tanpa menyimpan, lalu disimpan semua atau tidak sama sekali.
 * Nama yang sudah ada dilewati, jadi file yang sama aman diunggah dua kali.
 */
class ImportService extends Service
{
    /** Judul kolom sama dengan template di resources/js/pages/Impor.jsx. */
    public const MENU = ['name' => 'Item name', 'category' => 'Category', 'price' => 'Selling price', 'station' => 'Made at', 'recipe' => 'Recipe', 'groups' => 'Variants'];

    public const INGREDIENT = ['name' => 'Ingredient name', 'unit' => 'Unit', 'min_qty' => 'Minimum stock', 'qty' => 'Opening stock', 'cost' => 'Cost per unit'];

    private const MAX_ROWS = 500;

    private const MAX_BYTES = 1024 * 1024;

    public function __construct(private MenuService $menu, private StockService $stock) {}

    public function ingredients(string $csv, bool $save): array
    {
        return $this->import($csv, self::INGREDIENT, 'SELECT name FROM ingredients WHERE deleted=0', $save, fn ($r) => [
            'name' => Input::text($r['name'], 'Ingredient name', required: true, max: 80),
            'unit' => Input::text($r['unit'], 'Unit', required: true, max: 20),
            'min_qty' => Input::num(self::decimal($r['min_qty'], 'Minimum stock'), 'Minimum stock'),
            'qty' => Input::num(self::decimal($r['qty'], 'Opening stock'), 'Opening stock'),
            'cost' => Input::num(self::decimal($r['cost'], 'Cost per unit'), 'Cost per unit'),
        ], fn ($v) => $this->stock->save(null, $v));
    }

    public function menu(string $csv, bool $save): array
    {
        $ingredients = self::byName($this->all('SELECT id, name, unit FROM ingredients WHERE deleted=0'));
        $groups = self::byName($this->all('SELECT id, name FROM option_groups'));
        // Dicari lewat database, supaya huruf besar dan aksen dianggap sama persis seperti aturan nama unik kategori.
        $category = fn (string $name) => $this->get('SELECT id FROM categories WHERE name=?', $name)['id'] ?? null;

        return $this->import($csv, self::MENU, 'SELECT name FROM menu_items WHERE deleted=0', $save, function ($r) use ($ingredients, $groups, $category) {
            $name = Input::text($r['name'], 'Item name', required: true, max: 80);
            $cat = Input::text($r['category'], 'Category', required: true, max: 40);
            $station = ['bar' => 'bar', 'kitchen' => 'dapur', 'dapur' => 'dapur'][self::key($r['station'])] ?? $this->fail('Made at must be Bar or Kitchen');
            $recipe = [];
            foreach (self::parts($r['recipe']) as $part) {
                $i = preg_match('/^(.+):\s*([\d.,]+)\s*(\D*)$/u', $part, $m) ? self::pick($ingredients, $m[1], 'Ingredient') : $this->fail("Recipe \"$part\" must be written as Name: amount");
                if ($m[3] !== '' && self::key($m[3]) !== self::key($i['unit'])) {
                    $this->fail("{$i['name']} is measured in {$i['unit']}, not {$m[3]}");
                }
                if (isset($recipe[$i['id']])) {
                    $this->fail("{$i['name']} is used twice in the recipe");
                }
                $recipe[$i['id']] = ['ingredient_id' => $i['id'], 'qty' => Input::num(self::decimal($m[2], "Amount of {$i['name']}"), "Amount of {$i['name']}", 0.001)];
            }

            return [
                'name' => $name, 'category' => $cat, 'new_category' => ! $category($cat), 'price' => self::price($r['price']), 'station' => $station,
                'recipe' => array_values($recipe), 'groups' => array_map(fn ($g) => self::pick($groups, $g, 'Variant')['id'], self::parts($r['groups'])),
            ];
        }, function ($v) use ($category) {
            $id = $category($v['category']);
            if (! $id) {
                $this->menu->saveCategory(null, ['name' => $v['category']]);
                $id = $category($v['category']);
            }
            $this->menu->save(null, [...$v, 'category_id' => $id, 'active' => true, 'art' => $v['station'] === 'bar' ? 'minuman' : 'makanan']);
        });
    }

    /** @return array{rows: list<array>, added: int, skipped: int, errors: int, saved: bool} */
    private function import(string $csv, array $columns, string $existing, bool $save, Closure $read, Closure $add): array
    {
        $lines = $this->lines($csv, $columns);

        return $this->tx(function () use ($lines, $existing, $save, $read, $add) {
            $known = array_fill_keys(array_map(fn ($r) => self::key($r['name']), $this->all($existing)), true);
            [$seen, $rows] = [[], []];
            foreach ($lines as $line => $cells) {
                $key = self::key($cells['name']);
                $row = ['line' => $line, 'name' => $cells['name'], 'message' => ''];
                try {
                    if (str_starts_with($key, 'contoh ')) {
                        $row = [...$row, 'status' => 'skip', 'message' => 'Example row'];
                    } elseif (isset($known[$key])) {
                        $row = [...$row, 'status' => 'skip', 'message' => 'Already exists'];
                    } else {
                        $row = [...$row, 'status' => 'new', 'value' => $read($cells)];
                        if (isset($seen[$key])) {
                            $this->fail("Same name as row {$seen[$key]}");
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
    private function lines(string $csv, array $columns): array
    {
        if (strlen($csv) > self::MAX_BYTES) {
            $this->fail('The file is too large', 413);
        }
        if (str_starts_with($csv, "PK\x03\x04") || str_starts_with($csv, "\xD0\xCF\x11\xE0")) {
            $this->fail('This is an Excel file. In Excel choose Save As, then CSV, and upload that file.');
        }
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
        $at = null;
        $rows = [];
        for ($n = 1; ($cells = fgetcsv($file, null, $split, '"', '')) !== false; $n++) {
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
            $rows[$n] = array_map(fn ($i) => $cells[$i] ?? '', $at);
            if (count($rows) > self::MAX_ROWS) {
                $this->fail('One file can contain at most '.self::MAX_ROWS.' rows');
            }
        }

        return $rows ?: $this->fail('The file has no rows');
    }

    private static function key(string $s): string
    {
        return mb_strtolower(mb_trim(preg_replace('/\s+/u', ' ', $s)));
    }

    /** @return list<string> */
    private static function parts(string $s): array
    {
        return array_values(array_unique(array_filter(array_map(mb_trim(...), explode('|', $s)), fn ($p) => $p !== '')));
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
