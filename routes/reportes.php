<?php

use App\Http\Controllers\Admin\ReporteController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'activa', 'rol:administrador'])
    ->prefix('admin/reportes')
    ->name('admin.reportes.')
    ->controller(ReporteController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/excel', 'excel')->name('excel');
        Route::get('/pdf', 'pdf')->name('pdf');
    });
