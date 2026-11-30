<?php

use App\Http\Controllers\Cocina\CocinaController;
use App\Http\Controllers\Gestion\PedidoController as GestionPedidoController;
use App\Http\Controllers\Pedido\EstadoPedidoController;
use App\Http\Controllers\Reparto\RepartoController;
use Illuminate\Support\Facades\Route;

// RF-05 a RF-08: cocina, estados, seguimiento, notificaciones e historial.
Route::middleware(['auth', 'activa'])->group(function (): void {
    $id = '[0-9]{1,9}';

    Route::middleware('rol:cocina,administrador')->group(function (): void {
        Route::get('/cocina', [CocinaController::class, 'index'])->name('cocina.index');
        Route::get('/cocina/tablero', [CocinaController::class, 'tablero'])->name('cocina.tablero');
    });

    Route::patch('/pedidos/{idPedido}/estado', [EstadoPedidoController::class, 'update'])
        ->middleware('rol:caja,cocina,repartidor,administrador')
        ->where('idPedido', $id)
        ->name('pedidos.estado.update');

    Route::middleware('rol:repartidor')->group(function (): void {
        Route::get('/reparto', [RepartoController::class, 'index'])->name('reparto.index');
        Route::get('/reparto/lista', [RepartoController::class, 'lista'])->name('reparto.lista');
    });

    Route::middleware('rol:caja,administrador')
        ->prefix('gestion/pedidos')
        ->name('gestion.pedidos.')
        ->controller(GestionPedidoController::class)
        ->group(function () use ($id): void {
            Route::get('/', 'index')->name('index');
            Route::get('/tabla', 'tabla')->name('tabla');
            Route::get('/{idPedido}', 'show')->where('idPedido', $id)->name('show');
            Route::post('/{idPedido}/cancelar', 'cancelar')->where('idPedido', $id)->name('cancelar');
        });
});
