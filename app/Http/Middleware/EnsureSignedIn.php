<?php

namespace App\Http\Middleware;

use App\Exceptions\UserError;
use Closure;
use Illuminate\Http\Request;

class EnsureSignedIn
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()?->active) {
            throw new UserError('Please sign in first', 401);
        }

        return $next($request);
    }
}
