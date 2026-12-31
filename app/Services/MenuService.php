<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;

class MenuService extends Service
{
    /** Ilustrasi bawaan di public/menu. */
    public const ARTS = ['es-kopi-susu', 'americano', 'cappuccino', 'kopi-pandan', 'matcha-latte', 'cokelat-panas', 'teh-lemon', 'teh-telang', 'nasi-ayam', 'telur', 'roti-bakar', 'croissant', 'kentang', 'minuman', 'makanan'];

    private const MAX_PHOTO = 3 * 1024 * 1024;

    public function __construct(private OptionService $options) {}

    public function categories(): array
    {
        return $this->all('SELECT c.*, (SELECT COUNT(*) FROM menu_items m WHERE m.category_id=c.id AND m.deleted=0) AS items FROM categories c ORDER BY sort, id');
    }

    public function list(): array
    {
        $recipes = collect($this->all('SELECT r.*, i.name, i.unit, i.cost, i.qty AS stock FROM recipes r JOIN ingredients i ON i.id=r.ingredient_id'))->groupBy('menu_id');
        $links = collect($this->all('SELECT * FROM menu_groups ORDER BY group_id'))->groupBy('menu_id');

        return array_map(function ($m) use ($recipes, $links) {
            $recipe = $recipes->get($m['id'], collect())->all();

            return [
                ...$m, 'recipe' => $recipe, 'groups' => $links->get($m['id'], collect())->pluck('group_id')->all(),
                'hpp' => Input::round(array_sum(array_map(fn ($r) => $r['qty'] * $r['cost'], $recipe))),
                'portions' => OptionService::portions($recipe),
            ];
        }, $this->all('SELECT m.*, c.name AS category FROM menu_items m JOIN categories c ON c.id=m.category_id WHERE m.deleted=0 ORDER BY c.sort, c.id, m.name'));
    }

    public function save(?int $id, array $b): array
    {
        return $this->tx(function () use ($id, $b) {
            $v = [
                'name' => Input::text($b['name'] ?? null, 'Item name', required: true, max: 80),
                'category_id' => Input::int($b['category_id'] ?? null, 'Category', 1),
                'price' => Input::int($b['price'] ?? null, 'Price'),
                'station' => Input::oneOf($b['station'] ?? null, ['bar', 'dapur'], 'Station'),
                'active' => (bool) ($b['active'] ?? false),
                'art' => Input::oneOf($b['art'] ?? null, self::ARTS, 'Picture'),
            ];
            $this->get('SELECT 1 FROM categories WHERE id=?', $v['category_id']) ?? $this->fail('Category not found');
            if ($id) {
                $this->find($id);
                DB::table('menu_items')->where('id', $id)->update($v);
            } else {
                $id = DB::table('menu_items')->insertGetId($v);
            }
            $this->run('DELETE FROM recipes WHERE menu_id=?', $id);
            $seen = [];
            foreach (Input::list($b['recipe'] ?? []) as $r) {
                $ingredient_id = Input::int($r['ingredient_id'] ?? null, 'Ingredient', 1);
                $this->get('SELECT 1 FROM ingredients WHERE id=? AND deleted=0', $ingredient_id) ?? $this->fail('Ingredient not found');
                if (isset($seen[$ingredient_id])) {
                    $this->fail('The same ingredient is used twice in the recipe');
                }
                $seen[$ingredient_id] = true;
                DB::table('recipes')->insert(['menu_id' => $id, 'ingredient_id' => $ingredient_id, 'qty' => Input::num($r['qty'] ?? null, 'Ingredient amount', 0.001)]);
            }
            if (isset($b['groups'])) {
                $this->run('DELETE FROM menu_groups WHERE menu_id=?', $id);
                foreach (array_unique(array_map(fn ($g) => Input::int($g, 'Option group', 1), Input::list($b['groups']))) as $g) {
                    $this->options->link($id, $g);
                }
            }

            return ['id' => $id];
        });
    }

    public function setActive(int $id, bool $on): void
    {
        $this->find($id);
        DB::table('menu_items')->where('id', $id)->update(['active' => $on]);
    }

    public function delete(int $id): void
    {
        $this->tx(function () use ($id) {
            $this->run('UPDATE menu_items SET deleted=1 WHERE id=?', $id);
            $this->run('DELETE FROM menu_groups WHERE menu_id=?', $id);
            $this->run('DELETE FROM recipes WHERE menu_id=?', $id);
        });
    }

    private function find(int $id): array
    {
        return $this->get('SELECT * FROM menu_items WHERE id=? AND deleted=0', $id) ?? $this->fail('Item not found', 404);
    }

    /** @return array{type: string, data: string} */
    public function photo(int $id): array
    {
        return $this->get('SELECT type, data FROM menu_photos WHERE menu_id=?', $id) ?? $this->fail('Photo not found', 404);
    }

    public function setPhoto(int $id, string $data): void
    {
        if (strlen($data) > self::MAX_PHOTO) {
            $this->fail('The file is too large', 413);
        }
        $this->tx(function () use ($id, $data) {
            $this->find($id);
            // Jenis file dibaca dari isinya, bukan dari nama atau header.
            $type = match (true) {
                $data === '' => $this->fail('The photo is empty'),
                str_starts_with($data, "\xFF\xD8\xFF") => 'image/jpeg',
                substr($data, 1, 3) === 'PNG' => 'image/png',
                str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP' => 'image/webp',
                default => $this->fail('The photo must be JPG, PNG, or WebP'),
            };
            DB::table('menu_photos')->updateOrInsert(['menu_id' => $id], compact('type', 'data'));
            DB::table('menu_items')->where('id', $id)->update(['photo' => (string) (int) (microtime(true) * 1000)]);
        });
    }

    public function removePhoto(int $id): void
    {
        $this->tx(function () use ($id) {
            $this->run('DELETE FROM menu_photos WHERE menu_id=?', $id);
            $this->run('UPDATE menu_items SET photo=NULL WHERE id=?', $id);
        });
    }

    public function saveCategory(?int $id, array $b): void
    {
        $name = Input::text($b['name'] ?? null, 'Category name', required: true, max: 40);
        $this->tx(function () use ($id, $name) {
            if ($this->get('SELECT 1 FROM categories WHERE name=? AND id<>?', $name, $id ?? 0)) {
                $this->fail('This category name is already used');
            }
            if ($id) {
                $this->run('UPDATE categories SET name=? WHERE id=?', $name, $id);
            } else {
                DB::table('categories')->insert(['name' => $name, 'sort' => (int) DB::table('categories')->max('sort') + 1]);
            }
        });
    }

    public function deleteCategory(int $id): void
    {
        $this->tx(function () use ($id) {
            if ($this->get('SELECT 1 FROM menu_items WHERE category_id=? AND deleted=0', $id)) {
                $this->fail('The category still contains items. Move or delete them first.');
            }
            // Menu yang sudah dihapus tetap dipakai riwayat penjualan, jadi dipindah ke kategori lain.
            if ($this->get('SELECT 1 FROM menu_items WHERE category_id=?', $id)) {
                $other = $this->get('SELECT id FROM categories WHERE id<>? ORDER BY sort LIMIT 1', $id) ?? $this->fail('There must be at least one category');
                $this->run('UPDATE menu_items SET category_id=? WHERE category_id=?', $other['id'], $id);
            }
            $this->run('DELETE FROM categories WHERE id=?', $id);
        });
    }
}
