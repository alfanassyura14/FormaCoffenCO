<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;

/** Pilihan menu: ukuran, suhu, tambahan. */
class OptionService extends Service
{
    public function groups(): array
    {
        $recipes = collect($this->all('SELECT r.*, i.name, i.unit, i.cost, i.qty AS stock FROM option_recipes r JOIN ingredients i ON i.id=r.ingredient_id'))->groupBy('option_id');
        $options = collect($this->all('SELECT * FROM options ORDER BY sort, id'))->groupBy('group_id');
        $links = collect($this->all('SELECT * FROM menu_groups'))->groupBy('group_id');

        return array_map(fn ($g) => [
            ...$g,
            'menus' => $links->get($g['id'], collect())->pluck('menu_id')->all(),
            'options' => $options->get($g['id'], collect())->map(function ($o) use ($recipes) {
                $recipe = $recipes->get($o['id'], collect())->all();

                return [...$o, 'recipe' => $recipe, 'portions' => self::portions($recipe)];
            })->all(),
        ], $this->all('SELECT * FROM option_groups ORDER BY id'));
    }

    /** Porsi tersisa menurut stok; null = tidak dilacak. */
    public static function portions(array $recipe): ?int
    {
        $need = array_filter($recipe, fn ($r) => $r['qty'] > 0);

        return $need ? max(0, min(array_map(fn ($r) => (int) floor($r['stock'] / $r['qty'] + 1e-9), $need))) : null;
    }

    public function save(?int $id, array $b): array
    {
        return $this->tx(function () use ($id, $b) {
            $v = ['name' => Input::text($b['name'] ?? null, 'Group name', required: true, max: 40), 'kind' => Input::oneOf($b['kind'] ?? null, ['one', 'many'], 'Selection rule')];
            $options = is_array($b['options'] ?? null) && $b['options'] ? array_values($b['options']) : $this->fail('Add at least one option');
            if ($id) {
                $this->get('SELECT 1 FROM option_groups WHERE id=?', $id) ?? $this->fail('Option group not found', 404);
                DB::table('option_groups')->where('id', $id)->update($v);
            } else {
                $id = DB::table('option_groups')->insertGetId($v);
            }
            // Id pilihan lama dipertahankan supaya pesanan yang sedang disusun kasir tetap cocok.
            $old = DB::table('options')->where('group_id', $id)->pluck('id')->all();
            $names = [];
            foreach ($options as $sort => $o) {
                $name = Input::text($o['name'] ?? null, 'Option name', required: true, max: 40);
                $price = Input::int($o['price'] ?? null, 'Extra price for '.$name);
                if (in_array(mb_strtolower($name), $names, true)) {
                    $this->fail("Option $name is listed twice");
                }
                $names[] = mb_strtolower($name);
                $oid = $o['id'] ?? null;
                if (in_array($oid, $old, true)) {
                    $old = array_diff($old, [$oid]);
                    DB::table('options')->where('id', $oid)->update(compact('name', 'price', 'sort'));
                } else {
                    $oid = DB::table('options')->insertGetId(['group_id' => $id, ...compact('name', 'price', 'sort')]);
                }
                $this->saveRecipe($oid, $name, Input::list($o['recipe'] ?? []));
            }
            array_map($this->dropOption(...), $old);
            if (isset($b['menus'])) {
                $this->run('DELETE FROM menu_groups WHERE group_id=?', $id);
                foreach (array_unique(array_map(fn ($m) => Input::int($m, 'Item', 1), Input::list($b['menus']))) as $m) {
                    $this->link($m, $id);
                }
            }

            return ['id' => $id];
        });
    }

    private function saveRecipe(int $option_id, string $name, array $recipe): void
    {
        $this->run('DELETE FROM option_recipes WHERE option_id=?', $option_id);
        $seen = [];
        foreach ($recipe as $r) {
            $ingredient_id = Input::int($r['ingredient_id'] ?? null, 'Ingredient', 1);
            $this->get('SELECT 1 FROM ingredients WHERE id=? AND deleted=0', $ingredient_id) ?? $this->fail('Ingredient not found');
            if (isset($seen[$ingredient_id])) {
                $this->fail("The same ingredient is used twice in $name");
            }
            $seen[$ingredient_id] = true;
            $qty = Input::num($r['qty'] ?? null, 'Ingredient amount', -1e6, 1e6) ?: $this->fail("The ingredient amount in $name cannot be 0");
            DB::table('option_recipes')->insert(compact('option_id', 'ingredient_id', 'qty'));
        }
    }

    private function dropOption(int $id): void
    {
        $this->run('DELETE FROM option_recipes WHERE option_id=?', $id);
        $this->run('DELETE FROM options WHERE id=?', $id);
    }

    public function link(int $menu_id, int $group_id): void
    {
        $this->get('SELECT 1 FROM menu_items WHERE id=? AND deleted=0', $menu_id) ?? $this->fail('Item not found');
        $this->get('SELECT 1 FROM option_groups WHERE id=?', $group_id) ?? $this->fail('Option group not found');
        DB::table('menu_groups')->insert(compact('menu_id', 'group_id'));
    }

    public function delete(int $id): void
    {
        $this->tx(function () use ($id) {
            $this->run('DELETE FROM menu_groups WHERE group_id=?', $id);
            DB::table('options')->where('group_id', $id)->pluck('id')->each($this->dropOption(...));
            $this->run('DELETE FROM option_groups WHERE id=?', $id);
        });
    }

    /** Periksa pilihan yang dikirim kasir terhadap grup yang berlaku untuk menu ini. */
    public function chosen(array $menu, mixed $raw): array
    {
        $ids = array_map(fn ($x) => Input::int($x, 'Item option', 1), Input::list($raw ?? [], 'Invalid item options'));
        $out = [];
        foreach ($this->all('SELECT g.* FROM option_groups g JOIN menu_groups l ON l.group_id=g.id WHERE l.menu_id=? ORDER BY g.id', $menu['id']) as $g) {
            $picked = array_filter($this->all('SELECT * FROM options WHERE group_id=? ORDER BY sort, id', $g['id']), fn ($o) => in_array($o['id'], $ids, true));
            if ($g['kind'] === 'one' && count($picked) !== 1) {
                $this->fail("Choose one {$g['name']} for {$menu['name']}", 409);
            }
            array_push($out, ...array_values($picked));
        }
        if (count($out) !== count($ids)) {
            $this->fail("The options for {$menu['name']} have just changed. Choose them again in the order.", 409);
        }

        return $out;
    }

    /**
     * Bahan per porsi: resep menu ditambah pilihan, tidak pernah kurang dari nol.
     *
     * @return array<int, float> takaran per id bahan
     */
    public function needs(array $menu, array $options): array
    {
        $rows = $this->all('SELECT * FROM recipes WHERE menu_id=?', $menu['id']);
        foreach ($options as $o) {
            array_push($rows, ...$this->all('SELECT * FROM option_recipes WHERE option_id=?', $o['id']));
        }
        $need = [];
        foreach ($rows as $r) {
            $need[$r['ingredient_id']] = ($need[$r['ingredient_id']] ?? 0) + $r['qty'];
        }

        return array_filter($need, fn ($q) => $q > 1e-9);
    }
}
