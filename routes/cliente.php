<?php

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
});
