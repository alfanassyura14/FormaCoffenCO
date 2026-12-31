<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Akun keluar sendiri 24 jam setelah masuk, walau aplikasinya terus dipakai. */
class EndOldSession
{
    public const SECONDS = 24 * 60 * 60;

    private const KEY = 'masuk_pada';

    public function handle(Request $request, Closure $next)
    {
        if ($request->user()) {
            if (self::left() <= 0) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            } elseif (! $request->session()->has(self::KEY)) {
                self::start(); // sesi dari sebelum aturan ini ada: dihitung mulai sekarang
            }
        }

        return $next($request);
    }

    public static function start(): void
    {
        session([self::KEY => now()->getTimestamp()]);
    }

    /** Sisa detik sebelum akun keluar sendiri. */
    public static function left(): int
    {
        return session(self::KEY, now()->getTimestamp()) + self::SECONDS - now()->getTimestamp();
    }
}
