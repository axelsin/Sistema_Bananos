<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso: rol:cliente o rol:caja,administrador. Va después de "auth" y "activa". */
class VerificarRol
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if ($usuario === null || ! in_array($usuario->rol->value, $roles, true)) {
            abort(403, 'No tienes permiso para entrar aquí.');
        }

        // Sin sede no se puede limitar lo que ve, y nunca debe ver todas.
        if ($usuario->rol->requiereSede() && $usuario->id_sede === null) {
            abort(403, 'Tu cuenta no tiene una sede asignada.');
        }

        return $next($request);
    }
}
