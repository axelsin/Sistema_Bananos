<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Agrega las tablas y columnas que piden los RF. Si algo falla, no se aplica nada. */
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/rf_tablas.sql')));
    }

    public function down(): void
    {
        throw new RuntimeException('Las migraciones solo avanzan: corrige los cambios con una migración nueva.');
    }
};
