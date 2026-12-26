<?php

use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\SecurityHeaders;
use App\Services\EngineException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Env;

// Apache di Windows melayani permintaan dengan banyak thread, sedangkan putenv() berlaku untuk seluruh proses. Tanpa baris ini,
// permintaan bersamaan dapat sesaat kehilangan isi .env dan gagal dengan "No application encryption key".
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias(['usable' => EnsureAccountIsUsable::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(EngineException::class);
        $exceptions->render(function (EngineException $e, Request $request) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors(['engine' => $e->getMessage()]);
        });
        $exceptions->render(function (ConnectionException $e, Request $request) {
            $message = 'Mesin analisis Python tidak dapat dihubungi. Jalankan start_python_engine.bat.';

            return $request->expectsJson() ? response()->json(['message' => $message], 503) : back()->withErrors(['engine' => $message]);
        });
    })->create();
