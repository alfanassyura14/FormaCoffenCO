<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;

/** Purchase order baru mengubah stok dan kas saat barangnya diterima. */
class PurchaseService extends Service
{
    private const HEAD = 'SELECT p.*, s.name AS supplier, s.phone, (SELECT COUNT(*) FROM purchase_items i WHERE i.purchase_id=p.id) AS lines_n,
        (SELECT CAST(SUM(COALESCE(i.got_total, i.total)) AS SIGNED) FROM purchase_items i WHERE i.purchase_id=p.id) AS total FROM purchases p JOIN suppliers s ON s.id=p.supplier_id';

    public function __construct(private StockService $stock, private CashService $cash, private SupplierService $suppliers) {}

    /** Yang belum diterima selalu di atas. */
    public function list(): array
    {
        return $this->all(self::HEAD." ORDER BY p.status='dipesan' DESC, p.id DESC LIMIT 300");
    }

    public function show(int $id): array
    {
        $p = $this->get(self::HEAD.' WHERE p.id=?', $id) ?? $this->fail('Purchase order not found', 404);
        $p['items'] = $this->all('SELECT i.*, g.name, g.unit FROM purchase_items i JOIN ingredients g ON g.id=i.ingredient_id WHERE i.purchase_id=? ORDER BY i.id', $id);

        return $p;
    }

    public function save(?int $id, array $b, string $by): array
    {
        return $this->tx(function () use ($id, $b, $by) {
            $supplier_id = $this->suppliers->find(Input::int($b['supplier_id'] ?? null, 'Supplier', 1))['id'];
            $note = Input::text($b['note'] ?? null, 'Note');
            $items = [];
            foreach (Input::list($b['items'] ?? null) as $i) {
                $ingredient = $this->stock->find(Input::int($i['ingredient_id'] ?? null, 'Ingredient', 1));
                if (isset($items[$ingredient['id']])) {
                    $this->fail("{$ingredient['name']} is listed twice");
                }
                $items[$ingredient['id']] = ['ingredient_id' => $ingredient['id'], 'qty' => Input::num($i['qty'] ?? null, "Quantity of {$ingredient['name']}", 0.001), 'total' => Input::int($i['total'] ?? null, "Price of {$ingredient['name']}")];
            }
            if (! $items) {
                $this->fail('Add at least one ingredient');
            }
            if ($id) {
                $this->expect($id, 'dipesan');
                DB::table('purchases')->where('id', $id)->update(compact('supplier_id', 'note'));
                $this->run('DELETE FROM purchase_items WHERE purchase_id=?', $id);
            } else {
                $id = DB::table('purchases')->insertGetId([...compact('supplier_id', 'note'), 'code' => $this->nextCode(), 'ordered_at' => $this->now(), 'ordered_by' => $by]);
            }
            DB::table('purchase_items')->insert(array_map(fn ($i) => [...$i, 'purchase_id' => $id], array_values($items)));

            return ['id' => $id];
        });
    }

    /** Barang datang dan dibayar. Jumlah dan harganya boleh berbeda dari pesanan; 0 berarti tidak datang. */
    public function receive(int $id, array $b): void
    {
        $this->tx(function () use ($id, $b) {
            $p = $this->expect($id, 'dipesan');
            $account = Input::oneOf($b['account'] ?? null, CashService::ACCOUNTS, 'Account');
            $sent = array_column(array_filter(Input::list($b['items'] ?? null), 'is_array'), null, 'id');
            $got = [];
            foreach ($p['items'] as $i) {
                $qty = Input::num($sent[$i['id']]['qty'] ?? null, "Quantity of {$i['name']}");
                $got[] = [...$i, 'got_qty' => $qty, 'got_total' => $qty > 0 ? Input::int($sent[$i['id']]['total'] ?? null, "Price of {$i['name']}") : 0];
            }
            if (! array_filter(array_column($got, 'got_qty'))) {
                $this->fail('No goods received yet. If the order is off, use Cancel PO.');
            }
            $at = $this->now();
            $note = "{$p['code']}, {$p['supplier']}";
            $total = array_sum(array_column($got, 'got_total'));
            $cash_id = $total ? $this->cash->post($at, 'out', 'Belanja bahan', $account, $total, $note, 'stok') : null;
            foreach ($got as $i) {
                $this->run('UPDATE purchase_items SET got_qty=?, got_total=? WHERE id=?', $i['got_qty'], $i['got_total'], $i['id']);
                if ($i['got_qty'] > 0) {
                    $this->stock->move($i['ingredient_id'], 'beli', $i['got_qty'], $i['got_total'], cash_id: $cash_id, note: $note, at: $at, purchase_id: $id);
                }
            }
            DB::table('purchases')->where('id', $id)->update(['status' => 'diterima', 'received_at' => $at, 'account' => $account, 'cash_id' => $cash_id]);
        });
    }

    /** Salah menerima: stok dan kas dikembalikan, PO kembali menjadi dipesan. */
    public function unreceive(int $id): void
    {
        $this->tx(function () use ($id) {
            $p = $this->expect($id, 'diterima');
            if ($p['cash_id']) {
                $this->cash->assertNotInClosedShift($p['cash_id']);
            }
            foreach ($this->all('SELECT m.*, i.name, (SELECT MAX(x.id) FROM stock_moves x WHERE x.ingredient_id=m.ingredient_id) AS last FROM stock_moves m JOIN ingredients i ON i.id=m.ingredient_id WHERE m.purchase_id=?', $id) as $m) {
                if ($m['last'] !== $m['id']) {
                    $this->fail("The stock of {$m['name']} has changed since the goods were received. Correct it with Stock count on the Stock page.", 409);
                }
                $this->stock->revert($m);
            }
            $this->run('DELETE FROM cash WHERE id=?', $p['cash_id']);
            $this->run('UPDATE purchase_items SET got_qty=NULL, got_total=NULL WHERE purchase_id=?', $id);
            DB::table('purchases')->where('id', $id)->update(['status' => 'dipesan', 'received_at' => null, 'account' => null, 'cash_id' => null]);
        });
    }

    public function cancel(int $id): void
    {
        $this->tx(function () use ($id) {
            $this->expect($id, 'dipesan');
            $this->run("UPDATE purchases SET status='batal' WHERE id=?", $id);
        });
    }

    private function expect(int $id, string $status): array
    {
        $p = $this->show($id);

        return $p['status'] === $status ? $p : $this->fail('The status of this purchase order has changed. Reload the page.', 409);
    }

    private function nextCode(): string
    {
        $prefix = 'PO-'.now()->format('ymd').'-';

        return $prefix.str_pad((string) ($this->sum('SELECT COUNT(*) AS v FROM purchases WHERE code LIKE ?', $prefix.'%') + 1), 3, '0', STR_PAD_LEFT);
    }
}
