<?php

namespace App\Support;

use App\Exceptions\UserError;
use DateTimeImmutable;

/** Pemeriksa input. Nilai yang tidak sesuai langsung ditolak dengan pesan untuk pengguna. */
final class Input
{
    public static function int(mixed $v, string $label, int $min = 0, int $max = 1_000_000_000_000): int
    {
        if (is_float($v) && floor($v) === $v && abs($v) <= 2 ** 53) {
            $v = (int) $v;
        }
        if (! is_int($v) || $v < $min || $v > $max) {
            throw new UserError("$label is not valid");
        }

        return $v;
    }

    public static function num(mixed $v, string $label, float $min = 0, float $max = 1e9): int|float
    {
        if ((! is_int($v) && ! is_float($v)) || ! is_finite($v) || $v < $min || $v > $max) {
            throw new UserError("$label is not valid");
        }

        return $v;
    }

    public static function text(mixed $v, string $label, bool $required = false, int $max = 200): string
    {
        $s = is_string($v) ? mb_trim($v) : '';
        if ($required && $s === '') {
            throw new UserError("$label is required");
        }
        if (mb_strlen($s) > $max) {
            throw new UserError("$label is too long");
        }

        return $s;
    }

    public static function oneOf(mixed $v, array $list, string $label): string
    {
        return in_array($v, $list, true) ? $v : throw new UserError("$label is not valid");
    }

    /** @return array<mixed> */
    public static function list(mixed $v, string $message = 'The data is not valid'): array
    {
        return is_array($v) ? array_values($v) : throw new UserError($message);
    }

    public static function date(mixed $v, string $label = 'Date'): string
    {
        $d = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        if (! $d || $d->format('Y-m-d') !== $v) {
            throw new UserError("$label is not valid");
        }

        return $v;
    }

    /** Pembulatan rupiah: setengah selalu ke atas, juga untuk angka minus. */
    public static function round(int|float $v): int
    {
        return (int) floor($v + 0.5);
    }
}
