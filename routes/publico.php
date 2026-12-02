<?php

use App\Http\Controllers\DisponibilidadController;
use App\Http\Controllers\ImagenProductoController;
use Illuminate\Support\Facades\Route;

// Rutas sin sesión: solo muestran datos públicos de la carta.
// Sus límites están en AppServiceProvider: este archivo no se ejecuta con las rutas en caché.
Route::get('/sedes/{idSede}/disponibilidad', [DisponibilidadController::class, 'show'])
    ->where('idSede', '[0-9]{1,9}')
    ->middleware('throttle:disponibilidad')
    ->name('sedes.disponibilidad');

Route::get('/productos/{idProducto}/imagen', [ImagenProductoController::class, 'show'])
    ->where('idProducto', '[0-9]{1,9}')
    ->middleware('throttle:imagenes')
    ->name('productos.imagen');
