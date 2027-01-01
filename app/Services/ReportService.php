<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Carbon;

/** Pembatalan dicatat di tanggal pembatalannya, sama seperti uang dan stoknya, sehingga neraca seimbang di tanggal mana pun. */
class ReportService extends Service
{
    private const BEGINNING = '0000-01-01';

    public function __construct(private CashService $cash, private StockService $stock) {}

    /** @param  string  $col  nama kolom tetap dari kode, bukan input pengguna */
    private function sold(string $col, string $from, string $to): int
    {
        $span = $this->span($from, $to);

        return $this->sum("SELECT SUM($col) AS v FROM orders WHERE paid_at BETWEEN ? AND ?", ...$span) - $this->sum("SELECT SUM($col) AS v FROM orders WHERE voided_at BETWEEN ? AND ?", ...$span);
    }

    /** Penjualan bersih tiap hari, satu kueri untuk seluruh rentang. @return array<string, int> */
    private function soldByDay(string $from, string $to): array
    {
        $days = fn (string $at) => array_column($this->all("SELECT LEFT($at, 10) AS day, CAST(SUM(subtotal-discount) AS SIGNED) AS v FROM orders WHERE $at BETWEEN ? AND ? GROUP BY day", ...$this->span($from, $to)), 'v', 'day');
        $net = $days('paid_at');
        foreach ($days('voided_at') as $day => $v) {
            $net[$day] = ($net[$day] ?? 0) - $v;
        }

        return $net;
    }

    private function moved(array $types, string $from, string $to): int
    {
        $in = implode(',', array_fill(0, count($types), '?'));

        return $this->sum("SELECT SUM(value) AS v FROM stock_moves WHERE type IN ($in) AND at BETWEEN ? AND ?", ...$types, ...$this->span($from, $to));
    }

    private function cashBy(string $from, string $to): array
    {
        return $this->all('SELECT kind, category, CAST(SUM(amount) AS SIGNED) AS amount FROM cash WHERE at BETWEEN ? AND ? GROUP BY kind, category ORDER BY amount DESC', ...$this->span($from, $to));
    }

    private static function ofClass(array $rows, string $kind, string $class): array
    {
        return array_values(array_filter($rows, fn ($r) => $r['kind'] === $kind && (CashService::CATEGORIES[$kind][$r['category']] ?? null) === $class));
    }

    private static function add(array $rows): int
    {
        return array_sum(array_column($rows, 'amount'));
    }

    private function profit(string $from, string $to): array
    {
        $rows = $this->cashBy($from, $to);
        $gross = $this->sold('subtotal', $from, $to);
        $discount = $this->sold('discount', $from, $to);
        $net = $gross - $discount;
        $cogs = -$this->moved(['pakai', 'batal'], $from, $to);
        $loss = -$this->moved(['rusak', 'opname'], $from, $to);
        $expenses = self::ofClass($rows, 'out', 'beban');
        $expense = self::add($expenses);
        $other = self::add(self::ofClass($rows, 'in', 'pendapatan'));

        return [
            'gross' => $gross, 'discount' => $discount, 'net' => $net, 'cogs' => $cogs, 'grossProfit' => $net - $cogs, 'expenses' => $expenses, 'expense' => $expense,
            'loss' => $loss, 'other' => $other, 'profit' => $net - $cogs - $expense - $loss + $other, 'tax' => $this->sold('tax', $from, $to),
        ];
    }

    private function byMenu(string $from, string $to): array
    {
        return $this->all("SELECT MAX(oi.name) AS name, CAST(SUM(oi.qty) AS SIGNED) AS qty, CAST(SUM(oi.qty*oi.price) AS SIGNED) AS revenue, CAST(SUM(oi.cogs) AS SIGNED) AS cogs
            FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.status='paid' AND o.paid_at BETWEEN ? AND ? GROUP BY oi.menu_id ORDER BY revenue DESC", ...$this->span($from, $to));
    }

    public function report(mixed $from, mixed $to): array
    {
        [$from, $to] = [Input::date($from), Input::date($to)];
        if ($from > $to) {
            $this->fail('The start date is after the end date');
        }
        $before = $this->cashBy(self::BEGINNING, Carbon::parse($from)->subDay()->format('Y-m-d'));
        $flow = array_values(array_filter($this->cashBy($from, $to), fn ($r) => $r['category'] !== 'Pindah dana'));
        $signed = fn ($rows) => array_sum(array_map(fn ($r) => $r['kind'] === 'in' ? $r['amount'] : -$r['amount'], $rows));
        $ever = $this->cashBy(self::BEGINNING, $to);
        $pl = $this->profit(self::BEGINNING, $to);
        $net = fn ($class) => self::add(self::ofClass($ever, 'in', $class)) - self::add(self::ofClass($ever, 'out', $class));

        $assets = [
            ...array_map(fn ($a) => ['name' => $a['name'], 'amount' => $a['balance']], $this->cash->balances($to)),
            ['name' => 'Persediaan bahan', 'amount' => $this->sum('SELECT SUM(value) AS v FROM stock_moves WHERE at<=?', $to.'T23:59:59')],
            ['name' => 'Peralatan', 'amount' => -$net('aset')],
        ];
        $liabilities = [['name' => 'Utang pajak PB1', 'amount' => $pl['tax'] + $net('pajak')], ['name' => 'Pinjaman', 'amount' => $net('pinjaman')]];
        $equity = [
            ['name' => 'Modal pemilik (dikurangi prive)', 'amount' => $net('modal')],
            ['name' => 'Persediaan awal', 'amount' => $this->moved(['awal'], self::BEGINNING, $to)],
            ['name' => 'Laba ditahan', 'amount' => $pl['profit']],
        ];

        return [
            'profitLoss' => $this->profit($from, $to),
            'cashFlow' => ['opening' => $signed($before), 'rows' => $flow, 'closing' => $signed($ever)],
            'balance' => ['assets' => $assets, 'liabilities' => $liabilities, 'equity' => $equity, 'totalAssets' => self::add($assets), 'totalClaims' => self::add($liabilities) + self::add($equity)],
            'byMenu' => $this->byMenu($from, $to),
            'byMethod' => $this->all("SELECT method, COUNT(*) AS n, CAST(SUM(total) AS SIGNED) AS total FROM orders WHERE status='paid' AND paid_at BETWEEN ? AND ? GROUP BY method ORDER BY total DESC", ...$this->span($from, $to)),
        ];
    }

    public function dashboard(int $days = 14): array
    {
        Input::int($days, 'Range', 1, 90);
        $back = fn (int $n) => now()->subDays($n)->format('Y-m-d');
        $paid = fn (string $d, string $col) => $this->all("SELECT $col FROM orders WHERE status='paid' AND paid_at BETWEEN ? AND ?", ...$this->span($d, $d));
        $stat = fn (string $d) => ['sales' => $this->sold('subtotal-discount', $d, $d), 'trx' => $paid($d, 'COUNT(*) AS n')[0]['n'], 'cogs' => -$this->moved(['pakai', 'batal'], $d, $d)];
        $hours = array_count_values(array_map(fn ($o) => (int) substr($o['paid_at'], 11, 2), $paid($back(0), 'paid_at')));
        $top = $this->byMenu($back($days - 1), $back(0));
        usort($top, fn ($a, $b) => $b['qty'] <=> $a['qty']);
        $daily = $this->soldByDay($back($days - 1), $back(0));
        $low = array_filter($this->stock->ingredients(), fn ($i) => $i['qty'] <= $i['min_qty']);

        return [
            'today' => $stat($back(0)), 'yesterday' => $stat($back(1)),
            'daily' => array_map(fn ($n) => ['date' => $back($n), 'value' => $daily[$back($n)] ?? 0], range($days - 1, 0)),
            'hourly' => array_map(fn ($h) => ['hour' => $h, 'value' => $hours[$h] ?? 0], range(0, 23)),
            'top' => array_slice($top, 0, 6),
            'low' => array_map(fn ($i) => ['id' => $i['id'], 'name' => $i['name'], 'unit' => $i['unit'], 'qty' => $i['qty'], 'min_qty' => $i['min_qty']], array_values($low)),
            'balances' => $this->cash->balances(),
        ];
    }
}
