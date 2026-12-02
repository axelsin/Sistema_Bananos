<?php

use App\Http\Controllers\Cliente\CarritoController;
use App\Http\Controllers\Cliente\CheckoutController;
use App\Http\Controllers\Cliente\MenuController;
use App\Http\Controllers\Cliente\SedeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'activa', 'rol:cliente'])->name('cliente.')->group(function (): void {
    // RF-02: sede y carta
    Route::get('/sedes', [SedeController::class, 'index'])->name('sedes.index');
    Route::put('/sede', [SedeController::class, 'update'])->name('sede.update');
    Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
    Route::get('/menu/{idProducto}', [MenuController::class, 'show'])
        ->where('idProducto', '[0-9]{1,9}')
        ->name('menu.show');

    // RF-03: carrito
    Route::get('/carrito', [CarritoController::class, 'index'])->name('carrito.index');
    Route::post('/carrito/items', [CarritoController::class, 'store'])->name('carrito.items.store');
    Route::put('/carrito/items/{idDetalle}', [CarritoController::class, 'update'])
        ->where('idDetalle', '[0-9]{1,9}')
        ->name('carrito.items.update');
    Route::delete('/carrito/items/{idDetalle}', [CarritoController::class, 'destroy'])
        ->where('idDetalle', '[0-9]{1,9}')
        ->name('carrito.items.destroy');

    // RF-04: confirmación del pedido
    Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
});
