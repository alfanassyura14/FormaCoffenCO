<?php

namespace App\Services;

use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Facades\DB;

/** Pesanan (selalu lunas saat dibuat) dan antrean barista. */
class OrderService extends Service
{
    /** Tunai harus yang pertama; sisanya dicocokkan sendiri-sendiri saat tutup shift. */
    public const METHODS = ['Tunai', 'QRIS', 'Kartu', 'Transfer'];

    public function __construct(private SettingService $settings, private CashService $cash, private StockService $stock, private OptionService $options) {}

    private static function withOptions(array $item): array
    {
        return [...$item, 'options' => json_decode($item['options'], true)];
    }

    /** Lengkapi pesanan dengan isinya. */
    private function full(array $orders): array
    {
        if (! $orders) {
            return [];
        }
        $items = DB::table('order_items')->whereIntegerInRaw('order_id', array_column($orders, 'id'))->orderBy('id')->get()
            ->map(fn ($i) => self::withOptions((array) $i))->groupBy('order_id');
        $refunds = DB::table('refunds')->whereIntegerInRaw('order_id', array_column($orders, 'id'))->orderBy('id')->pluck('status', 'order_id'); // yang terakhir

        return array_map(fn ($o) => [...$o, 'items' => $items->get($o['id'], collect())->all(), 'refund' => $refunds[$o['id']] ?? null], $orders);
    }

    public function find(int $id): array
    {
        return $this->full([$this->get('SELECT * FROM orders WHERE id=?', $id) ?? $this->fail('Order not found', 404)])[0];
    }

    public function sales(mixed $from, mixed $to): array
    {
        return $this->full($this->all('SELECT * FROM orders WHERE paid_at BETWEEN ? AND ? ORDER BY paid_at DESC, id DESC', ...$this->span(Input::date($from), Input::date($to))));
    }

    public function checkout(array $b, User $user): array
    {
        return $this->tx(function () use ($b, $user) {
            // Kunci dari layar bayar: permintaan yang terkirim dua kali tidak menagih dua kali.
            $key = Input::text($b['key'] ?? null, 'Payment key', max: 64) ?: null;
            if ($key && $again = $this->get('SELECT * FROM orders WHERE `key`=?', $key)) {
                return $this->full([$again])[0];
            }
            $shift = $this->currentShift() ?? $this->fail('Open a shift before accepting payments', 409);
            if ($shift['user_id'] !== $user->id) {
                $this->fail("{$shift['cashier']}'s shift is still open. Close it first, then open a shift in your name.", 409);
            }
            $type = Input::oneOf($b['type'] ?? null, ['dine', 'takeaway'], 'Order type');
            $items = is_array($b['items'] ?? null) && $b['items'] ? $b['items'] : $this->fail('No items selected');
            $lines = array_map($this->line(...), array_values($items));

            $subtotal = array_sum(array_map(fn ($l) => $l['price'] * $l['qty'], $lines));
            $method = Input::oneOf($b['method'] ?? null, self::METHODS, 'Payment method');
            $discount = Input::int($b['discount'] ?? 0, 'Discount', 0, $subtotal);
            $tax = Input::round(($subtotal - $discount) * $this->settings->settings()['tax_rate'] / 100);
            $total = $subtotal - $discount + $tax;
            if (array_key_exists('expected', $b) && $b['expected'] !== $total) {
                $this->fail('The price or tax has just changed. Close the payment and open it again.', 409);
            }
            $received = $method === 'Tunai' ? Input::int($b['received'] ?? null, 'Amount received') : $total;
            if ($received < $total) {
                $this->fail('The amount received is less than the total');
            }

            $at = $this->now();
            $code = $this->nextCode();
            $id = DB::table('orders')->insertGetId([
                'code' => $code, 'type' => $type,
                'customer' => Input::text($b['customer'] ?? null, 'Customer name', max: 60),
                'cashier' => $user->name, 'shift_id' => $shift['id'], 'key' => $key, 'paid_at' => $at,
                'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $total, 'method' => $method, 'received' => $received, 'change' => $received - $total,
            ]);
            $cogs = 0;
            foreach ($lines as ['menu' => $m, 'options' => $opts, 'price' => $price, 'qty' => $qty, 'note' => $note]) {
                $cost = 0;
                $label = implode(', ', [$m['name'], ...array_column($opts, 'name')]);
                foreach ($this->options->needs($m, $opts) as $ingredient => $q) {
                    $cost -= $this->stock->move($ingredient, 'pakai', -$q * $qty, order_id: $id, note: $label, at: $at);
                }
                DB::table('order_items')->insert([
                    'order_id' => $id, 'menu_id' => $m['id'], 'name' => $m['name'], 'price' => $price, 'qty' => $qty, 'note' => $note, 'station' => $m['station'], 'sent_at' => $at, 'cogs' => $cost,
                    'options' => json_encode(array_map(fn ($o) => ['id' => $o['id'], 'name' => $o['name'], 'price' => $o['price']], $opts), JSON_UNESCAPED_UNICODE),
                ]);
                $cogs += $cost;
            }
            $this->run('UPDATE orders SET cogs=? WHERE id=?', $cogs, $id);
            if ($total) {
                $this->cash->post($at, 'in', 'Penjualan', self::accountOf($method), $total, "$code, $method", 'penjualan', $id);
            }

            return $this->find($id);
        });
    }

    private function line(mixed $it): array
    {
        $m = $this->get('SELECT * FROM menu_items WHERE id=? AND deleted=0', Input::int($it['menu_id'] ?? null, 'Item', 1)) ?? $this->fail('Item not found');
        if (! $m['active']) {
            $this->fail("{$m['name']} is not on sale right now");
        }
        $options = $this->options->chosen($m, $it['options'] ?? []);

        return [
            'menu' => $m, 'options' => $options, 'price' => $m['price'] + array_sum(array_column($options, 'price')),
            'qty' => Input::int($it['qty'] ?? null, 'Quantity', 1, 999), 'note' => Input::text($it['note'] ?? null, 'Note'),
        ];
    }

    private static function accountOf(string $method): string
    {
        return $method === 'Tunai' ? 'Kas' : 'Bank';
    }

    /** Nomor urut harian: YYMMDD-001. */
    private function nextCode(): string
    {
        $prefix = now()->format('ymd').'-';

        return $prefix.str_pad((string) ($this->sum('SELECT MAX(CAST(SUBSTR(code,8) AS UNSIGNED)) AS v FROM orders WHERE code LIKE ?', $prefix.'%') + 1), 3, '0', STR_PAD_LEFT);
    }

    /** Hanya lewat RefundService, setelah disetujui admin. Tanpa $restock, bahan yang sudah terpakai tetap menjadi biaya. */
    public function void(int $id, array $b, bool $restock = true): array
    {
        return $this->tx(function () use ($id, $b, $restock) {
            $o = $this->get('SELECT * FROM orders WHERE id=?', $id) ?? $this->fail('Transaction not found', 404);
            if ($o['status'] !== 'paid') {
                $this->fail('This transaction cannot be voided', 409);
            }
            $reason = Input::text($b['reason'] ?? null, 'Reason', required: true);
            $at = $this->now();
            $this->run("UPDATE orders SET status='void',voided_at=?,void_reason=? WHERE id=?", $at, $reason, $id);
            foreach ($restock ? $this->all("SELECT * FROM stock_moves WHERE order_id=? AND type='pakai' ORDER BY id", $id) : [] as $m) {
                $this->stock->move($m['ingredient_id'], 'batal', -$m['qty'], -$m['value'], order_id: $id, note: 'Batal '.$o['code'], at: $at);
            }
            if ($o['total']) {
                $this->cash->post($at, 'out', 'Pengembalian penjualan', self::accountOf($o['method']), $o['total'], "{$o['code']}, $reason", 'penjualan', $id);
            }

            return $this->find($id);
        });
    }

    // ---------- Barista ----------

    /** Yang belum selesai, ditambah yang selesai dalam 30 menit terakhir. */
    public function queue(): array
    {
        $rows = $this->all("SELECT oi.*, o.code, o.customer, o.type FROM order_items oi JOIN orders o ON o.id=oi.order_id
            WHERE o.status<>'void' AND (oi.done_at IS NULL OR oi.done_at>=?) ORDER BY oi.sent_at, oi.id", now()->subMinutes(30)->format('Y-m-d\TH:i:s'));
        $groups = [];
        foreach ($rows as $r) {
            $key = $r['order_id'].'|'.$r['sent_at'];
            $groups[$key] ??= ['key' => $key, 'order_id' => $r['order_id'], 'code' => $r['code'], 'type' => $r['type'], 'customer' => $r['customer'], 'sent_at' => $r['sent_at'], 'items' => []];
            $groups[$key]['items'][] = self::withOptions($r);
        }

        return array_values($groups);
    }

    public function setDone(mixed $ids, bool $done): void
    {
        $ids = array_map(fn ($id) => Input::int($id, 'Item', 1), Input::list($ids));
        DB::table('order_items')->whereIntegerInRaw('id', $ids)->update(['done_at' => $done ? $this->now() : null]);
    }
}
