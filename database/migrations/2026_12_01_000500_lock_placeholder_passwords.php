<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * El script trae usuarios con un texto de ejemplo en lugar de un hash. Con ese valor,
     * Laravel daría un error 500 al iniciar sesión. Se reemplaza por un hash aleatorio que
     * nadie conoce; las demás contraseñas no cambian.
     */
    public function up(): void
    {
        DB::table('bananos.usuario')
            ->where('password_hash', '$2a$10$REEMPLAZAR_HASH_BCRYPT')
            ->update(['password_hash' => Hash::make(Str::random(64))]);
    }

    public function down(): void
    {
        throw new RuntimeException('Las migraciones solo avanzan: corrige los cambios con una migración nueva.');
    }
};
