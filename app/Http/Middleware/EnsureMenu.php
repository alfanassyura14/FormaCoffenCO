<?php

namespace App\Http\Middleware;

use App\Exceptions\UserError;
use Closure;
use Illuminate\Http\Request;

/** boleh:stok,po = cukup punya salah satu menu itu. */
class EnsureMenu
{
    public function handle(Request $request, Closure $next, string ...$menus)
    {
        if (! array_intersect($menus, $request->user()->menus())) {
            throw new UserError('Your account does not have access to this menu', 403);
        }

        return $next($request);
    }
}
