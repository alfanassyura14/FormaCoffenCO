<?php

namespace App\Http\Middleware;

use App\Exceptions\UserError;
use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()->isAdmin()) {
            throw new UserError('This page is for admins only', 403);
        }

        return $next($request);
    }
}
