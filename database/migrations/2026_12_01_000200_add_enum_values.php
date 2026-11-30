<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * PostgreSQL no deja usar un valor nuevo de un enum en la misma transacción que lo crea.
     * Por eso esta migración va aparte y sin transacción. Se puede repetir si se interrumpe.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        // Una sentencia por llamada: juntas formarían una transacción implícita.
        DB::unprepared("ALTER TYPE bananos.rol_usuario ADD VALUE IF NOT EXISTS 'caja' AFTER 'cliente'");
        DB::unprepared("ALTER TYPE bananos.estado_pedido ADD VALUE IF NOT EXISTS 'pendiente_pago' BEFORE 'recibido'");
    }

    public function down(): void
    {
        throw new RuntimeException('Las migraciones solo avanzan: PostgreSQL no permite quitar valores de un enum.');
    }
};
