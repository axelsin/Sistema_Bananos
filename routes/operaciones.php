<?php

use App\Http\Controllers\Cocina\CocinaController;
use Illuminate\Support\Facades\Route;

// RF-05 a RF-08: cocina, estados, seguimiento, notificaciones e historial.
Route::middleware(['auth', 'activa'])->group(function (): void {
    Route::middleware('rol:cocina,administrador')->group(function (): void {
        Route::get('/cocina', [CocinaController::class, 'index'])->name('cocina.index');
        Route::get('/cocina/tablero', [CocinaController::class, 'tablero'])->name('cocina.tablero');
    });
});
