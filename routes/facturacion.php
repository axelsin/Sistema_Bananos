<?php

use App\Http\Controllers\ComprobanteController;
use App\Http\Controllers\PagoController;
use Illuminate\Support\Facades\Route;

// Estas páginas muestran datos de pago: el navegador no debe guardarlas.
Route::middleware(['auth', 'activa', 'cache.headers:private;no_store'])
    ->where(['idPedido' => '[0-9]{1,9}', 'idPago' => '[0-9]{1,9}'])
    ->group(function (): void {
        // RF-11: pago del cliente (C07 y C07b)
        Route::middleware('rol:cliente')
            ->prefix('/pedidos/{idPedido}/pago')
            ->name('pagos.')
            ->group(function (): void {
                Route::get('/', [PagoController::class, 'mostrar'])->name('mostrar');
                Route::post('/', [PagoController::class, 'registrar'])->name('registrar');
                Route::get('/estado', [PagoController::class, 'estado'])->name('estado');
            });

        // RF-12: comprobante (C08). El DAO revisa si el usuario puede verlo.
        Route::middleware('rol:cliente,caja,administrador')
            ->prefix('/pedidos/{idPedido}/comprobante')
            ->name('comprobantes.')
            ->group(function (): void {
                Route::get('/', [ComprobanteController::class, 'mostrar'])->name('mostrar');
                Route::get('/pdf', [ComprobanteController::class, 'pdf'])->name('pdf');
            });
    });
