<?php

use App\Exceptions\ReglaNegocioException;
use App\Http\Middleware\VerificarCuentaActiva;
use App\Http\Middleware\VerificarRol;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Rutas públicas sin sesión: se consultan a menudo y no deben modificarla.
            if (is_file($publico = base_path('routes/publico.php'))) {
                Route::group([], $publico);
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'activa' => VerificarCuentaActiva::class,
            'rol' => VerificarRol::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Son avisos para el usuario, no fallas del sistema.
        $exceptions->dontReport(ReglaNegocioException::class);
        $exceptions->render(fn (ReglaNegocioException $error, Request $request) => $request->expectsJson()
            ? response()->json(['message' => $error->getMessage()], 409)
            : back()->with('error', $error->getMessage()));
    })->create();