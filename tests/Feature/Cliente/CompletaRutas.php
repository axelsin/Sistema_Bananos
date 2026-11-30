<?php

namespace Tests\Feature\Cliente;

use Illuminate\Support\Facades\Route;

/** Agrega rutas de prueba solo si los otros módulos todavía no tienen las suyas. */
trait CompletaRutas
{
    protected function completarRutas(): void
    {
        $rutas = [
            'login' => '/login',
            'pagos.mostrar' => '/prueba-pago/{idPedido}',
            'cliente.pedidos.show' => '/prueba-pedido/{idPedido}',
        ];

        foreach ($rutas as $nombre => $uri) {
            if (! Route::has($nombre)) {
                Route::middleware('web')->get($uri, fn () => $nombre)->name($nombre);
            }
        }

        Route::getRoutes()->refreshNameLookups();
    }
}
