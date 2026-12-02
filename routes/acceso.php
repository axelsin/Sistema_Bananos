<?php

use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegistroController;
use App\Http\Controllers\InicioController;
use Illuminate\Support\Facades\Route;

// RF-01: inicio, login, registro y salida.
Route::get('/', InicioController::class)->middleware('activa')->name('inicio');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/registro', [RegistroController::class, 'create'])->name('registro');
    Route::post('/registro', [RegistroController::class, 'store'])->middleware('throttle:registro')->name('registro.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// RF-09: cuentas del personal.
Route::middleware(['auth', 'activa', 'rol:administrador'])
    ->prefix('admin/usuarios')
    ->name('admin.usuarios.')
    ->controller(UsuarioController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/crear', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{idUsuario}/editar', 'edit')->where('idUsuario', '[0-9]{1,9}')->name('edit');
        Route::put('/{idUsuario}', 'update')->where('idUsuario', '[0-9]{1,9}')->name('update');
        Route::patch('/{idUsuario}/activo', 'cambiarActivo')->where('idUsuario', '[0-9]{1,9}')->name('activo');
    });
