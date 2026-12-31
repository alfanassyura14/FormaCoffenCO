<?php

use App\Exceptions\UserError;
use App\Http\Middleware\EndOldSession;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureMenu;
use App\Http\Middleware\EnsureSignedIn;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Input dirapikan sendiri di App\Support\Input, supaya password tidak ikut dipotong spasinya.
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);
        $middleware->web(append: [EndOldSession::class]);
        $middleware->alias(['masuk' => EnsureSignedIn::class, 'admin' => EnsureAdmin::class, 'boleh' => EnsureMenu::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(UserError::class);
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            $status = match (true) {
                $e instanceof UserError => $e->status,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };
            $message = $e instanceof UserError ? $e->getMessage() : match ($status) {
                404, 405 => 'Address not found',
                413 => 'The file is too large',
                419 => 'Your session has expired. Reload the page.',
                400 => 'The data is not valid',
                default => 'Something went wrong on the server',
            };

            return response()->json(['error' => $message], $status);
        });
    })->create();
