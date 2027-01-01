<?php

namespace App\Services;

use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ShiftService extends Service
{
    public function __construct(private CashService $cash) {}

    /** Ringkas, karena ikut terkirim di setiap penyegaran. Angkanya diambil lewat current() saat shift akan ditutup. */
    public function status(User $user): array
    {
        $s = $this->currentShift();

        return [
            'current' => $s ? ['id' => $s['id'], 'cashier' => $s['cashier'], 'opened_at' => $s['opened_at'], 'opening' => $s['opening'], 'mine' => $s['user_id'] === $user->id] : null,
            'last' => $this->get('SELECT cashier, counted, closed_at FROM shifts WHERE closed_at IS NOT NULL ORDER BY id DESC LIMIT 1'),
        ];
    }

    /** Total transaksi dan uang yang seharusnya ada di shift yang sedang buka, untuk formulir tutup shift. */
    public function current(User $user): array
    {
        return $this->detail($this->mine($this->currentShift() ?? $this->fail('No shift is open', 409), $user));
    }

    private function mine(array $s, User $user): array
    {
        if ($s['user_id'] !== $user->id && ! $user->isAdmin()) {
            $this->fail("This shift belongs to {$s['cashier']}. Only {$s['cashier']} or an admin can close it.", 403);
        }

        return $s;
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
            $this->mine($s, $user);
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
                $this->fail(implode(', ', $off).' does not match the records. Check again, or write the reason if the amount is correct.', 409);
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
        return $this->details($this->all('SELECT * FROM shifts WHERE opened_at BETWEEN ? AND ? ORDER BY id DESC', ...$this->span(Input::date($from), Input::date($to))));
    }

    private function detail(array $s): array
    {
        return $this->details([$s])[0];
    }

    /** Angka semua shift diambil sekaligus, jadi jumlah kuerinya tetap walau shift-nya banyak. */
    private function details(array $shifts): array
    {
        if (! $shifts) {
            return [];
        }
        $ids = array_column($shifts, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $by = fn (string $sql) => collect($this->all($sql, ...$ids))->groupBy('shift_id')->map->all();
        $cash = $by("SELECT shift_id, kind, category, account, COUNT(*) AS n, CAST(SUM(amount) AS SIGNED) AS amount FROM cash WHERE shift_id IN ($in) GROUP BY shift_id, kind, category, account ORDER BY kind, amount DESC");
        $sold = $by("SELECT shift_id, method, COUNT(*) AS n, CAST(SUM(total) AS SIGNED) AS total, CAST(SUM(discount) AS SIGNED) AS discount FROM orders WHERE shift_id IN ($in) GROUP BY shift_id, method");
        // Pengembalian dihitung di shift saat uangnya dikembalikan, sama seperti uang laci.
        $refunds = $by("SELECT c.shift_id, o.method, CAST(SUM(c.amount) AS SIGNED) AS amount FROM cash c JOIN orders o ON o.id=c.order_id WHERE c.shift_id IN ($in) AND c.kind='out' GROUP BY c.shift_id, o.method");
        $prev = $by("SELECT s.id AS shift_id, p.cashier, p.counted FROM shifts s JOIN shifts p ON p.id=(SELECT MAX(x.id) FROM shifts x WHERE x.id<s.id) WHERE s.id IN ($in)");

        return array_map(fn ($s) => self::summary($s, $cash[$s['id']] ?? [], $sold[$s['id']] ?? [], $refunds[$s['id']] ?? [], $prev[$s['id']][0] ?? null), $shifts);
    }

    private static function summary(array $s, array $cash, array $sold, array $refunds, ?array $prev): array
    {
        $drawer = array_values(array_map(fn ($r) => Arr::except($r, 'shift_id'), array_filter($cash, fn ($r) => $r['account'] === 'Kas')));
        $expected = $s['closed_at'] ? $s['expected'] : $s['opening'] + array_sum(array_map(fn ($r) => $r['kind'] === 'in' ? $r['amount'] : -$r['amount'], $drawer));
        $sales = array_column($sold, null, 'method');
        $refunded = array_column($refunds, 'amount', 'method');
        $counts = json_decode($s['counts'], true);
        // Cara bayar yang sudah tidak dipakai (Transfer) tetap muncul di shift lama yang memakainya, supaya totalnya tidak berubah.
        $counted = array_keys(array_filter($counts ?? [], fn ($c) => $c['expected'] || $c['counted']));
        $names = array_values(array_unique([...OrderService::METHODS, ...array_keys($sales), ...array_diff(array_keys($refunded), ['Tunai']), ...$counted]));
        $methods = array_map(fn ($method) => ['method' => $method, 'n' => $sales[$method]['n'] ?? 0, 'total' => $sales[$method]['total'] ?? 0], $names);
        $noncash = array_map(function ($m) use ($refunded, $counts) {
            $refund = $refunded[$m['method']] ?? 0;
            $c = $counts[$m['method']] ?? null;

            return [...$m, 'refund' => $refund, 'expected' => $c ? $c['expected'] : $m['total'] - $refund, 'counted' => $c['counted'] ?? null, 'diff' => $c ? $c['counted'] - $c['expected'] : null];
        }, array_slice($methods, 1));
        unset($s['counts']);

        return [
            ...$s, 'expected' => $expected, 'diff' => $s['closed_at'] ? $s['counted'] - $expected : null,
            'drawer' => $drawer, 'methods' => $methods, 'noncash' => $noncash,
            'discount' => array_sum(array_column($sold, 'discount')),
            'prev' => $prev ? Arr::except($prev, 'shift_id') : null,
        ];
    }
}
