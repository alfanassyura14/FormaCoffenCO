<?php

namespace App\Services;

use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Facades\DB;

class ShiftService extends Service
{
    public function __construct(private CashService $cash) {}

    /** Untuk kasir: tanpa angka seharusnya, supaya uang benar-benar dihitung. */
    public function status(User $user): array
    {
        $s = $this->currentShift();

        return [
            'current' => $s ? ['id' => $s['id'], 'cashier' => $s['cashier'], 'opened_at' => $s['opened_at'], 'opening' => $s['opening'], 'mine' => $s['user_id'] === $user->id] : null,
            'last' => $this->get('SELECT cashier, counted, closed_at FROM shifts WHERE closed_at IS NOT NULL ORDER BY id DESC LIMIT 1'),
        ];
    }

    public function open(array $b, User $user): array
    {
        return $this->tx(function () use ($b, $user) {
            if ($s = $this->currentShift()) {
                $this->fail("{$s['cashier']}'s shift is still open. Close it before opening a new one.", 409);
            }
            DB::table('shifts')->insert(['user_id' => $user->id, 'cashier' => $user->name, 'opened_at' => $this->now(), 'opening' => Input::int($b['opening'] ?? null, 'Opening cash')]);

            return $this->status($user);
        });
    }

    public function close(array $b, User $user): array
    {
        return $this->tx(function () use ($b, $user) {
            $s = $this->currentShift() ?? $this->fail('No shift is open', 409);
            if (array_key_exists('id', $b) && $b['id'] !== $s['id']) {
                $this->fail('This shift is already closed', 409);
            }
            if ($s['user_id'] !== $user->id && ! $user->isAdmin()) {
                $this->fail("This shift belongs to {$s['cashier']}. Only {$s['cashier']} or an admin can close it.", 403);
            }
            $counted = Input::int($b['counted'] ?? null, 'Cash in drawer');
            $note = Input::text($b['note'] ?? null, 'Note');
            ['expected' => $expected, 'noncash' => $noncash] = $this->detail($s);
            $diff = $counted - $expected;
            $at = $this->now();

            $counts = [];
            $off = $diff ? [self::label('Tunai')] : [];
            foreach ($noncash as $m) {
                $c = Input::int($b['noncash'][$m['method']] ?? 0, self::label($m['method']));
                $counts[$m['method']] = ['expected' => $m['expected'], 'counted' => $c];
                if ($c !== $m['expected']) {
                    $off[] = self::label($m['method']);
                }
            }
            if ($off && $note === '') {
                $this->fail(implode(', ', $off).' does not match the records. Check again, or add a note if the amount is correct.', 409);
            }
            DB::table('shifts')->where('id', $s['id'])->update(['closed_at' => $at, 'closed_by' => $user->name, 'expected' => $expected, 'counted' => $counted, 'counts' => json_encode($counts), 'note' => $note]);
            // Hanya selisih tunai yang mengubah saldo; uang nontunai tetap mengikuti transaksinya.
            if ($diff) {
                // Shift sudah ditutup di atas, jadi catatan ini tidak ikut dihitung lagi ke shift mana pun.
                $this->cash->post($at, $diff > 0 ? 'in' : 'out', CashService::SHIFT_DIFF, 'Kas', abs($diff), "Shift {$s['cashier']}, $note", 'shift');
            }

            return $this->detail($this->get('SELECT * FROM shifts WHERE id=?', $s['id']));
        });
    }

    /** Nama cara bayar untuk pesan; yang tersimpan tetap Tunai dan Kartu. */
    private static function label(string $method): string
    {
        return ['Tunai' => 'Cash', 'Kartu' => 'Card'][$method] ?? $method;
    }

    public function list(mixed $from, mixed $to): array
    {
        return array_map($this->detail(...), $this->all('SELECT * FROM shifts WHERE opened_at BETWEEN ? AND ? ORDER BY id DESC', ...$this->span(Input::date($from), Input::date($to))));
    }

    private function detail(array $s): array
    {
        $rows = $this->all('SELECT kind, category, account, COUNT(*) AS n, CAST(SUM(amount) AS SIGNED) AS amount FROM cash WHERE shift_id=? GROUP BY kind, category, account ORDER BY kind, amount DESC', $s['id']);
        $drawer = array_values(array_filter($rows, fn ($r) => $r['account'] === 'Kas'));
        $expected = $s['closed_at'] ? $s['expected'] : $s['opening'] + array_sum(array_map(fn ($r) => $r['kind'] === 'in' ? $r['amount'] : -$r['amount'], $drawer));
        $sold = array_column($this->all('SELECT method, COUNT(*) AS n, CAST(SUM(total) AS SIGNED) AS total FROM orders WHERE shift_id=? GROUP BY method', $s['id']), null, 'method');
        $methods = array_map(fn ($method) => $sold[$method] ?? ['method' => $method, 'n' => 0, 'total' => 0], OrderService::METHODS);
        $counts = json_decode($s['counts'], true);
        // Pengembalian dihitung di shift saat uangnya dikembalikan, sama seperti uang laci.
        $noncash = array_map(function ($m) use ($s, $counts) {
            $refund = $this->sum("SELECT SUM(c.amount) AS v FROM cash c JOIN orders o ON o.id=c.order_id WHERE c.shift_id=? AND c.kind='out' AND o.method=?", $s['id'], $m['method']);
            $c = $counts[$m['method']] ?? null;

            return [...$m, 'refund' => $refund, 'expected' => $c ? $c['expected'] : $m['total'] - $refund, 'counted' => $c['counted'] ?? null, 'diff' => $c ? $c['counted'] - $c['expected'] : null];
        }, array_slice($methods, 1));
        unset($s['counts']);

        return [
            ...$s, 'expected' => $expected, 'diff' => $s['closed_at'] ? $s['counted'] - $expected : null,
            'drawer' => $drawer, 'methods' => $methods, 'noncash' => $noncash,
            'discount' => $this->sum('SELECT SUM(discount) AS v FROM orders WHERE shift_id=?', $s['id']),
            'prev' => $this->get('SELECT cashier, counted FROM shifts WHERE id<? ORDER BY id DESC LIMIT 1', $s['id']),
        ];
    }
}
