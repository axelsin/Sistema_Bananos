<?php

use App\Http\Controllers\Admin\InventarioController;
use App\Http\Controllers\Admin\ProductoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'activa', 'rol:administrador'])
    ->prefix('admin')
    ->name('admin.')
    ->where(['idProducto' => '[0-9]{1,9}', 'idSede' => '[0-9]{1,9}'])
    ->group(function () {
        Route::get('/productos', [ProductoController::class, 'index'])->name('productos.index');
        Route::get('/productos/crear', [ProductoController::class, 'create'])->name('productos.create');
        Route::post('/productos', [ProductoController::class, 'store'])->name('productos.store');
        Route::get('/productos/{idProducto}/editar', [ProductoController::class, 'edit'])->name('productos.edit');
        Route::put('/productos/{idProducto}', [ProductoController::class, 'update'])->name('productos.update');
        Route::patch('/productos/{idProducto}/disponibilidad', [ProductoController::class, 'cambiarDisponibilidad'])
            ->name('productos.disponibilidad');

        Route::get('/inventario/estado', [InventarioController::class, 'estado'])->name('inventario.estado');
        Route::post('/inventario/{idSede}/{idProducto}/movimientos', [InventarioController::class, 'registrarMovimiento'])
            ->name('inventario.movimientos.store');
        Route::post('/inventario/{idSede}/{idProducto}/conteos', [InventarioController::class, 'registrarConteo'])
            ->name('inventario.conteos.store');
        Route::patch('/inventario/{idSede}/{idProducto}/minimo', [InventarioController::class, 'actualizarMinimo'])
            ->name('inventario.minimo');
    });
