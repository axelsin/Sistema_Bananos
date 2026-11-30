<?php

use App\Http\Controllers\ComprobanteController;
use Illuminate\Support\Facades\Route;

// Estas páginas muestran datos de pago: el navegador no debe guardarlas.
Route::middleware(['auth', 'activa', 'cache.headers:private;no_store'])
    ->where(['idPedido' => '[0-9]{1,9}', 'idPago' => '[0-9]{1,9}'])
    ->group(function (): void {
        // RF-12: comprobante (C08). El DAO revisa si el usuario puede verlo.
        Route::middleware('rol:cliente,caja,administrador')
            ->prefix('/pedidos/{idPedido}/comprobante')
            ->name('comprobantes.')
            ->group(function (): void {
                Route::get('/', [ComprobanteController::class, 'mostrar'])->name('mostrar');
                Route::get('/pdf', [ComprobanteController::class, 'pdf'])->name('pdf');
            });
    });
