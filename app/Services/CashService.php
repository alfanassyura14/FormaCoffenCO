<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CashService extends Service
{
    public const ACCOUNTS = ['Kas', 'Bank'];

    /** Hanya dibuat otomatis saat shift ditutup, tidak bisa dicatat manual. */
    public const SHIFT_DIFF = 'Selisih kas';

    /** Kelas menentukan posisi di laporan: beban/pendapatan masuk laba rugi, sisanya hanya neraca dan arus kas. */
    public const CATEGORIES = [
        'in' => ['Modal pemilik' => 'modal', 'Pendapatan lain' => 'pendapatan', 'Pinjaman diterima' => 'pinjaman', self::SHIFT_DIFF => 'pendapatan'],
        'out' => [
            'Gaji karyawan' => 'beban', 'Sewa tempat' => 'beban', 'Listrik & air' => 'beban', 'Internet' => 'beban', 'Pemasaran' => 'beban',
            'Perlengkapan' => 'beban', 'Perawatan' => 'beban', 'Beban lain' => 'beban', 'Beli peralatan' => 'aset', 'Setor pajak PB1' => 'pajak',
            'Bayar pinjaman' => 'pinjaman', 'Ambil pribadi (prive)' => 'modal', self::SHIFT_DIFF => 'beban',
        ],
    ];

    /** @return list<string> */
    public static function manualCategories(string $kind): array
    {
        return array_values(array_diff(array_keys(self::CATEGORIES[$kind]), [self::SHIFT_DIFF]));
    }

    /** Satu-satunya pintu catatan kas baru. Catatan yang terjadi sejak shift dibuka ditandai dengan shift itu. */
    public function post(string $at, string $kind, string $category, string $account, int $amount, string $note = '', string $source = 'manual', ?int $order_id = null, ?string $pair = null): int
    {
        $s = $this->currentShift();
        $shift_id = $s && $at >= $s['opened_at'] ? $s['id'] : null;

        return DB::table('cash')->insertGetId(compact('at', 'kind', 'category', 'account', 'amount', 'note', 'source', 'order_id', 'pair', 'shift_id'));
    }

    public function assertNotInClosedShift(int $cashId): void
    {
        if ($this->get("SELECT 1 FROM cash c JOIN shifts s ON s.id=c.shift_id WHERE c.id=? AND s.closed_at IS NOT NULL AND (c.account='Kas' OR c.pair IS NOT NULL)", $cashId)) {
            $this->fail('This cash entry was already counted in a closed shift, so it cannot be deleted', 409);
        }
    }

    public function balances(?string $until = null): array
    {
        $sums = array_column($this->all("SELECT account, CAST(SUM(CASE kind WHEN 'in' THEN amount ELSE -amount END) AS SIGNED) AS v FROM cash WHERE at<=? GROUP BY account", ($until ?? '9999-12-31').'T23:59:59'), 'v', 'account');

        return array_map(fn ($name) => ['name' => $name, 'balance' => $sums[$name] ?? 0], self::ACCOUNTS);
    }

    public function list(mixed $from, mixed $to): array
    {
        return $this->all('SELECT * FROM cash WHERE at BETWEEN ? AND ? ORDER BY at DESC, id DESC', ...$this->span(Input::date($from), Input::date($to)));
    }

    public function add(array $b): void
    {
        $kind = Input::oneOf($b['kind'] ?? null, ['in', 'out'], 'Type');
        $at = $this->entryAt($b['date'] ?? null);
        $category = Input::oneOf($b['category'] ?? null, self::manualCategories($kind), 'Category');
        $account = Input::oneOf($b['account'] ?? null, self::ACCOUNTS, 'Account');
        $amount = Input::int($b['amount'] ?? null, 'Amount', 1);
        $note = Input::text($b['note'] ?? null, 'Note');
        $this->tx(fn () => $this->post($at, $kind, $category, $account, $amount, $note));
    }

    public function transfer(array $b): void
    {
        $from = Input::oneOf($b['from'] ?? null, self::ACCOUNTS, 'Account');
        $to = $from === 'Kas' ? 'Bank' : 'Kas';
        $amount = Input::int($b['amount'] ?? null, 'Amount', 1);
        $at = $this->entryAt($b['date'] ?? null);
        $note = Input::text($b['note'] ?? null, 'Note');
        $pair = $at.'#'.Str::random(12);
        $this->tx(function () use ($from, $to, $amount, $at, $note, $pair) {
            foreach ([['out', $from], ['in', $to]] as [$kind, $account]) {
                $this->post($at, $kind, 'Pindah dana', $account, $amount, $note, 'transfer', pair: $pair);
            }
        });
    }

    public function delete(int $id): void
    {
        $this->tx(function () use ($id) {
            $c = $this->get('SELECT * FROM cash WHERE id=?', $id) ?? $this->fail('Entry not found', 404);
            $this->assertNotInClosedShift($id);
            match ($c['source']) {
                'manual' => $this->run('DELETE FROM cash WHERE id=?', $id),
                'transfer' => $this->run('DELETE FROM cash WHERE pair=?', $c['pair']),
                default => $this->fail('Automatic entries cannot be deleted from here'),
            };
        });
    }

    private function entryAt(mixed $date): string
    {
        $d = Input::date($date);
        if ($d > $this->today()) {
            $this->fail('The date cannot be in the future');
        }

        return $d === $this->today() ? $this->now() : $d.'T12:00:00';
    }
}
