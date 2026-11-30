<?php

namespace App\Providers;

use App\Support\BaseDePruebas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Bloquea migrate:fresh, refresh, reset, rollback y db:wipe fuera de la base de pruebas.
        DB::prohibitDestructiveCommands(! BaseDePruebas::esSegura());

        // Fuera de producción, avisa de consultas N+1 y de atributos que no existen.
        Model::shouldBeStrict(! $this->app->isProduction());

        Paginator::defaultView('layouts.paginacion');
    }
}
