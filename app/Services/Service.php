<?php

namespace App\Services;

use App\Exceptions\UserError;
use Closure;
use Illuminate\Support\Facades\DB;

abstract class Service
{
    /** @return list<array<string, mixed>> */
    protected function all(string $sql, mixed ...$args): array
    {
        return array_map(fn ($row) => (array) $row, DB::select($sql, $args));
    }

    /** @return array<string, mixed>|null */
    protected function get(string $sql, mixed ...$args): ?array
    {
        return $this->all($sql, ...$args)[0] ?? null;
    }

    protected function run(string $sql, mixed ...$args): int
    {
        return DB::affectingStatement($sql, $args);
    }

    /** Hasil SUM atau COUNT dari kolom v. */
    protected function sum(string $sql, mixed ...$args): int
    {
        return (int) ($this->get($sql, ...$args)['v'] ?? 0);
    }

    /**
     * Semua perubahan data antre di satu kunci, jadi dua permintaan bersamaan
     * tidak bisa memakai nomor pesanan, stok, atau shift yang sama.
     */
    protected function tx(Closure $fn): mixed
    {
        return DB::transaction(function () use ($fn) {
            DB::select("SELECT `key` FROM settings WHERE `key`='name' FOR UPDATE");

            return $fn();
        }, 3);
    }

    protected function now(): string
    {
        return now()->format('Y-m-d\TH:i:s');
    }

    protected function today(): string
    {
        return now()->format('Y-m-d');
    }

    /** Batas waktu untuk kolom teks jam toko: [awal hari pertama, akhir hari terakhir]. */
    protected function span(string $from, string $to): array
    {
        return [$from.'T00:00:00', $to.'T23:59:59'];
    }

    /** Satu laci, jadi hanya satu shift yang buka. */
    protected function currentShift(): ?array
    {
        return $this->get('SELECT * FROM shifts WHERE closed_at IS NULL');
    }

    protected function fail(string $message, int $status = 400): never
    {
        throw new UserError($message, $status);
    }
}
