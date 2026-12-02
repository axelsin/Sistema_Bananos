<?php

use App\Support\EsquemaBase;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Carga el script del equipo, que nunca incluye DROP SCHEMA.
     * Si alguien ya lo ejecutó completo, usa ese esquema sin cambiar nada.
     */
    public function up(): void
    {
        $actual = EsquemaBase::actual(DB::connection());

        if (EsquemaBase::sinInstalar($actual)) {
            // SET LOCAL termina con la transacción de esta migración.
            DB::statement('SET LOCAL search_path TO bananos');
            // El archivo se envía completo: separarlo por ";" rompería las funciones.
            DB::unprepared(EsquemaBase::sql());

            return;
        }

        $diferencias = EsquemaBase::diferencias($actual);

        if ($diferencias !== []) {
            throw new RuntimeException(
                "El esquema bananos ya existe, pero no coincide con el script. No se cambió nada:\n- "
                .implode("\n- ", $diferencias)
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Las migraciones solo avanzan: corrige los cambios con una migración nueva.');
    }
};
