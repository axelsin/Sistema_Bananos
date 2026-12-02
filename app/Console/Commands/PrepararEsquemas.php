<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepararEsquemas extends Command
{
    protected $signature = 'bananos:preparar-esquemas';

    protected $description = 'Crea los esquemas bananos y laravel si no existen (ejecutar antes de migrate)';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->components->error('Este proyecto solo funciona con PostgreSQL.');

            return self::FAILURE;
        }

        // No borra ni modifica nada que ya exista.
        DB::statement('CREATE SCHEMA IF NOT EXISTS bananos');
        DB::statement('CREATE SCHEMA IF NOT EXISTS laravel');

        $this->components->info('Esquemas listos: bananos y laravel.');

        return self::SUCCESS;
    }
}
