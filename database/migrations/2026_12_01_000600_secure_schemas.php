<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Segunda protección para los esquemas bananos y laravel. La API de Supabase ya no puede
     * entrar en ellos, pero así sus tablas siguen protegidas si alguien los expone por error.
     *
     * RLS queda sin políticas. El sistema sigue funcionando porque se conecta con el
     * propietario de las tablas. Las tablas que se creen después también deben activar RLS.
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE
                v_objeto RECORD;
                v_rol    TEXT;
            BEGIN
                FOR v_objeto IN
                    SELECT c.oid::regclass AS nombre, c.relkind
                      FROM pg_class c
                      JOIN pg_namespace n ON n.oid = c.relnamespace
                     WHERE n.nspname IN ('bananos', 'laravel') AND c.relkind IN ('r', 'v')
                LOOP
                    IF v_objeto.relkind = 'r' THEN
                        EXECUTE format('ALTER TABLE %s ENABLE ROW LEVEL SECURITY', v_objeto.nombre);
                    ELSE
                        -- Sin esta opción, la vista usa los permisos de su propietario y se salta RLS.
                        EXECUTE format('ALTER VIEW %s SET (security_invoker = true)', v_objeto.nombre);
                    END IF;
                END LOOP;

                REVOKE ALL ON SCHEMA bananos, laravel FROM PUBLIC;
                REVOKE ALL ON ALL FUNCTIONS IN SCHEMA bananos, laravel FROM PUBLIC;

                -- Los roles de la API solo existen en Supabase, no en la base de pruebas.
                FOR v_rol IN SELECT rolname FROM pg_roles WHERE rolname IN ('anon', 'authenticated')
                LOOP
                    EXECUTE format('REVOKE ALL ON SCHEMA bananos, laravel FROM %I', v_rol);
                    EXECUTE format('REVOKE ALL ON ALL TABLES IN SCHEMA bananos, laravel FROM %I', v_rol);
                    EXECUTE format('REVOKE ALL ON ALL SEQUENCES IN SCHEMA bananos, laravel FROM %I', v_rol);
                    EXECUTE format('REVOKE ALL ON ALL FUNCTIONS IN SCHEMA bananos, laravel FROM %I', v_rol);
                END LOOP;
            END;
            $$;
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Las migraciones solo avanzan: corrige los cambios con una migración nueva.');
    }
};
