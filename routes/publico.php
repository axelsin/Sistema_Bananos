<?php

use App\Http\Controllers\DisponibilidadController;
use App\Http\Controllers\ImagenProductoController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

// Rutas sin sesión: solo muestran datos públicos de la carta. Cada una tiene su propio límite por IP.
// PENDIENTE: con "php artisan route:cache" este archivo no se ejecuta y las dos rutas responden 500.
// No se debe usar ese comando ni "optimize" hasta mover los límites a un proveedor de servicios.
RateLimiter::for('disponibilidad', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
RateLimiter::for('imagenes', fn (Request $request) => Limit::perMinute(300)->by((string) $request->ip()));

Route::get('/sedes/{idSede}/disponibilidad', [DisponibilidadController::class, 'show'])
    ->where('idSede', '[0-9]{1,9}')
    ->middleware('throttle:disponibilidad')
    ->name('sedes.disponibilidad');

Route::get('/productos/{idProducto}/imagen', [ImagenProductoController::class, 'show'])
    ->where('idProducto', '[0-9]{1,9}')
    ->middleware('throttle:imagenes')
    ->name('productos.imagen');
