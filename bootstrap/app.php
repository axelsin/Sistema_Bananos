<?php

use App\Exceptions\ReglaNegocioException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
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
