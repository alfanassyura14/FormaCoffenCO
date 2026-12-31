<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;

class StockService extends Service
{
    public function __construct(private CashService $cash) {}

    /** Satu-satunya pintu perubahan stok. value kosong = pakai harga rata-rata. */
    public function move(int $ingredient_id, string $type, int|float $qty, ?int $value = null, ?int $order_id = null, ?int $cash_id = null, string $note = '', ?string $at = null, ?int $purchase_id = null): int
    {
        $at ??= $this->now();
        $i = $this->get('SELECT * FROM ingredients WHERE id=?', $ingredient_id) ?? $this->fail('Ingredient not found', 404);
        $q = self::tidy($i['qty'] + $qty);
        $value ??= $q == 0 ? -$i['value'] : Input::round($qty * $i['cost']);
        $total = $i['value'] + $value;
        $cost = $q > 0 && $total > 0 ? $total / $q : ($i['cost'] ?: ($qty > 0 ? $value / $qty : 0));
        $this->run('UPDATE ingredients SET qty=?, value=?, cost=? WHERE id=?', $q, $total, $cost, $ingredient_id);
        DB::table('stock_moves')->insert(compact('ingredient_id', 'type', 'qty', 'value', 'order_id', 'cash_id', 'note', 'at', 'purchase_id'));

        return $value;
    }

    /** Buang sisa pembulatan pecahan. */
    private static function tidy(int|float $q): float
    {
        return round($q, 6) + 0.0;
    }

    public function find(int $id): array
    {
        return $this->get('SELECT * FROM ingredients WHERE id=? AND deleted=0', $id) ?? $this->fail('Ingredient not found', 404);
    }

    private function isFresh(int $id): bool
    {
        return ! $this->get("SELECT 1 FROM stock_moves WHERE ingredient_id=? AND type<>'awal'", $id);
    }

    public function ingredients(): array
    {
        return $this->all("SELECT i.*, (SELECT COUNT(*) FROM recipes r WHERE r.ingredient_id=i.id) AS used_in,
            NOT EXISTS (SELECT 1 FROM stock_moves m WHERE m.ingredient_id=i.id AND m.type<>'awal') AS fresh FROM ingredients i WHERE deleted=0 ORDER BY name");
    }

    public function save(?int $id, array $b): array
    {
        return $this->tx(function () use ($id, $b) {
            $v = ['name' => Input::text($b['name'] ?? null, 'Ingredient name', required: true, max: 80), 'unit' => Input::text($b['unit'] ?? null, 'Unit', required: true, max: 20), 'min_qty' => Input::num($b['min_qty'] ?? null, 'Minimum stock')];
            if ($id) {
                $this->find($id);
                DB::table('ingredients')->where('id', $id)->update($v);
            } else {
                $id = DB::table('ingredients')->insertGetId($v);
            }
            // Stok awal boleh ditulis ulang selama belum ada belanja atau penjualan.
            if (array_key_exists('qty', $b) && $this->isFresh($id)) {
                $qty = Input::num($b['qty'], 'Opening stock');
                $cost = Input::num($b['cost'] ?? null, 'Cost per unit');
                $this->run('DELETE FROM stock_moves WHERE ingredient_id=?', $id);
                $this->run('UPDATE ingredients SET qty=0,value=0,cost=? WHERE id=?', $cost, $id);
                if ($qty > 0) {
                    $this->move($id, 'awal', $qty, Input::round($qty * $cost), note: 'Stok awal');
                }
            }

            return ['id' => $id];
        });
    }

    public function delete(int $id): void
    {
        $this->tx(function () use ($id) {
            $i = $this->get('SELECT * FROM ingredients WHERE id=?', $id) ?? $this->fail('Ingredient not found', 404);
            if ($this->get('SELECT 1 FROM recipes WHERE ingredient_id=?', $id)) {
                $this->fail('The ingredient is still used in an item recipe');
            }
            if ($this->get('SELECT 1 FROM option_recipes WHERE ingredient_id=?', $id)) {
                $this->fail('The ingredient is still used in an item variant');
            }
            if ($this->get("SELECT 1 FROM purchase_items i JOIN purchases p ON p.id=i.purchase_id WHERE i.ingredient_id=? AND p.status='dipesan'", $id)) {
                $this->fail('The ingredient is still in a purchase order that has not been received');
            }
            if ($i['qty'] != 0 || $i['value'] !== 0) {
                if (! $this->isFresh($id)) {
                    $this->fail('The stock is not zero yet. Do a stock count to 0 first.');
                }
                $this->run('DELETE FROM stock_moves WHERE ingredient_id=?', $id);
                $this->run('UPDATE ingredients SET qty=0,value=0 WHERE id=?', $id);
            }
            $this->run('UPDATE ingredients SET deleted=1 WHERE id=?', $id);
        });
    }

    public function in(int $id, array $b): void
    {
        $this->tx(function () use ($id, $b) {
            $qty = Input::num($b['qty'] ?? null, 'Quantity', 0.001);
            $total = Input::int($b['total'] ?? null, 'Total price');
            $account = Input::oneOf($b['account'] ?? null, CashService::ACCOUNTS, 'Account');
            $i = $this->find($id);
            $note = Input::text($b['note'] ?? null, 'Note');
            $at = $this->now();
            $cash = $total ? $this->cash->post($at, 'out', 'Belanja bahan', $account, $total, $note === '' ? $i['name'] : "{$i['name']}, $note", 'stok') : null;
            $this->move($id, 'beli', $qty, $total, cash_id: $cash, note: $note, at: $at);
        });
    }

    public function waste(int $id, array $b): void
    {
        $this->tx(function () use ($id, $b) {
            $i = $this->find($id);
            $qty = Input::num($b['qty'] ?? null, 'Quantity', 0.001);
            if ($qty > $i['qty']) {
                $this->fail("The stock of {$i['name']} is only {$i['qty']} {$i['unit']}");
            }
            $this->move($id, 'rusak', -$qty, note: Input::text($b['note'] ?? null, 'Note'));
        });
    }

    public function count(int $id, array $b): void
    {
        $this->tx(function () use ($id, $b) {
            $i = $this->find($id);
            $diff = self::tidy(Input::num($b['qty'] ?? null, 'Quantity') - $i['qty']);
            if ($diff != 0) {
                $this->move($id, 'opname', $diff, note: Input::text($b['note'] ?? null, 'Note'));
            }
        });
    }

    public function moves(?int $ingredient = null): array
    {
        return $this->all(self::MOVES.($ingredient ? ' WHERE m.ingredient_id=?' : '').' ORDER BY m.id DESC LIMIT 200', ...($ingredient ? [$ingredient] : []));
    }

    /** undoable: hanya catatan terakhir tiap bahan, supaya harga rata-rata tetap benar. Penerimaan PO dibatalkan dari PO-nya. */
    private const MOVES = "SELECT m.*, i.name, i.unit, o.code, (m.type IN ('beli','rusak','opname') AND m.purchase_id IS NULL AND m.id=(SELECT MAX(x.id) FROM stock_moves x WHERE x.ingredient_id=m.ingredient_id)) AS undoable
        FROM stock_moves m JOIN ingredients i ON i.id=m.ingredient_id LEFT JOIN orders o ON o.id=m.order_id";

    public function undo(int $id): void
    {
        $this->tx(function () use ($id) {
            $m = $this->get(self::MOVES.' WHERE m.id=?', $id) ?? $this->fail('Stock entry not found', 404);
            if (! $m['undoable']) {
                $this->fail('Only the latest entry of each ingredient can be undone');
            }
            if ($m['cash_id']) {
                $this->cash->assertNotInClosedShift($m['cash_id']);
            }
            $this->revert($m);
            if ($m['cash_id']) {
                $this->run('DELETE FROM cash WHERE id=?', $m['cash_id']);
            }
        });
    }

    /** Hapus satu catatan dan kembalikan stoknya. Pemanggil memastikan ini catatan terakhir bahannya. */
    public function revert(array $m): void
    {
        $i = $this->get('SELECT * FROM ingredients WHERE id=?', $m['ingredient_id']);
        $q = self::tidy($i['qty'] - $m['qty']);
        $v = $i['value'] - $m['value'];
        $this->run('UPDATE ingredients SET qty=?,value=?,cost=? WHERE id=?', $q, $v, $q > 0 && $v > 0 ? $v / $q : $i['cost'], $i['id']);
        $this->run('DELETE FROM stock_moves WHERE id=?', $m['id']);
    }
}
