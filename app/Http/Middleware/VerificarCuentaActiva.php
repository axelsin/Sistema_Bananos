<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Cierra la sesión de una cuenta que el administrador desactivó mientras estaba en uso. */
class VerificarCuentaActiva
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario === null || $usuario->activo) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $mensaje = 'Tu cuenta está desactivada. Comunícate con un administrador.';

        return $request->expectsJson()
            ? response()->json(['message' => $mensaje], 401)
            : redirect()->route('login')->with('error', $mensaje);
    }
}
