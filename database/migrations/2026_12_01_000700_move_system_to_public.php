<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pasa el sistema del esquema bananos a public, con sus datos.
     *
     * Antes guarda en respaldo_public los objetos de public que tienen el mismo nombre.
     * No borra ni cambia filas. Si algo falla, no se aplica ningún cambio.
     */
    public function up(): void
    {
        DB::statement("SET LOCAL lock_timeout = '10s'");

        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE
                v_objeto RECORD;
                v_rol    TEXT;
            BEGIN
                -- 1. Respaldo de lo que ya había en public con el mismo nombre
                IF EXISTS (
                    SELECT 1 FROM pg_class a JOIN pg_class b ON b.relname = a.relname
                     WHERE a.relnamespace = 'bananos'::regnamespace AND a.relkind IN ('r', 'v')
                       AND b.relnamespace = 'public'::regnamespace
                ) OR EXISTS (
                    SELECT 1 FROM pg_type a JOIN pg_type b ON b.typname = a.typname
                     WHERE a.typnamespace = 'bananos'::regnamespace AND a.typtype = 'e'
                       AND b.typnamespace = 'public'::regnamespace
                ) OR EXISTS (
                    SELECT 1 FROM pg_proc a JOIN pg_proc b ON b.proname = a.proname
                     WHERE a.pronamespace = 'bananos'::regnamespace
                       AND b.pronamespace = 'public'::regnamespace
                ) THEN
                    IF to_regnamespace('respaldo_public') IS NOT NULL THEN
                        RAISE EXCEPTION 'El esquema respaldo_public ya existe. No se cambió nada.';
                    END IF;
                    CREATE SCHEMA respaldo_public;
                    REVOKE ALL ON SCHEMA respaldo_public FROM PUBLIC;

                    FOR v_objeto IN
                        SELECT b.relname, b.relkind FROM pg_class a JOIN pg_class b ON b.relname = a.relname
                         WHERE a.relnamespace = 'bananos'::regnamespace AND a.relkind IN ('r', 'v')
                           AND b.relnamespace = 'public'::regnamespace
                    LOOP
                        IF v_objeto.relkind = 'r' THEN
                            EXECUTE format('ALTER TABLE public.%I SET SCHEMA respaldo_public', v_objeto.relname);
                        ELSIF v_objeto.relkind = 'v' THEN
                            EXECUTE format('ALTER VIEW public.%I SET SCHEMA respaldo_public', v_objeto.relname);
                        ELSE
                            RAISE EXCEPTION 'public.% no es una tabla ni una vista. No se cambió nada.', v_objeto.relname;
                        END IF;
                    END LOOP;

                    FOR v_objeto IN
                        SELECT b.typname FROM pg_type a JOIN pg_type b ON b.typname = a.typname
                         WHERE a.typnamespace = 'bananos'::regnamespace AND a.typtype = 'e'
                           AND b.typnamespace = 'public'::regnamespace AND b.typtype = 'e'
                    LOOP
                        EXECUTE format('ALTER TYPE public.%I SET SCHEMA respaldo_public', v_objeto.typname);
                    END LOOP;

                    -- Sus triggers deben seguir usando las tablas del respaldo.
                    FOR v_objeto IN
                        SELECT DISTINCT b.oid, b.oid::regprocedure AS firma
                          FROM pg_proc a JOIN pg_proc b ON b.proname = a.proname
                         WHERE a.pronamespace = 'bananos'::regnamespace
                           AND b.pronamespace = 'public'::regnamespace
                    LOOP
                        EXECUTE format('ALTER FUNCTION %s SET search_path = respaldo_public, pg_temp', v_objeto.firma);
                        EXECUTE format('ALTER FUNCTION %s SET SCHEMA respaldo_public', v_objeto.firma);
                    END LOOP;
                END IF;

                -- 2. El sistema pasa a public. Las tablas llevan sus índices, secuencias,
                --    triggers, permisos y RLS. Si aún queda un nombre repetido, todo se deshace.
                FOR v_objeto IN
                    SELECT relname, relkind FROM pg_class
                     WHERE relnamespace = 'bananos'::regnamespace AND relkind IN ('r', 'v')
                LOOP
                    IF v_objeto.relkind = 'r' THEN
                        EXECUTE format('ALTER TABLE bananos.%I ENABLE ROW LEVEL SECURITY', v_objeto.relname);
                        EXECUTE format('ALTER TABLE bananos.%I SET SCHEMA public', v_objeto.relname);
                    ELSE
                        EXECUTE format('ALTER VIEW bananos.%I SET (security_invoker = true)', v_objeto.relname);
                        EXECUTE format('ALTER VIEW bananos.%I SET SCHEMA public', v_objeto.relname);
                    END IF;

                    -- La Data API puede exponer public: sus roles no deben tener ningún permiso.
                    EXECUTE format('REVOKE ALL ON TABLE public.%I FROM PUBLIC', v_objeto.relname);
                    FOR v_rol IN SELECT rolname FROM pg_roles WHERE rolname IN ('anon', 'authenticated')
                    LOOP
                        EXECUTE format('REVOKE ALL ON TABLE public.%I FROM %I', v_objeto.relname, v_rol);
                    END LOOP;
                END LOOP;

                FOR v_objeto IN
                    SELECT typname FROM pg_type
                     WHERE typnamespace = 'bananos'::regnamespace AND typtype = 'e'
                LOOP
                    EXECUTE format('ALTER TYPE bananos.%I SET SCHEMA public', v_objeto.typname);
                END LOOP;

                FOR v_objeto IN
                    SELECT oid, oid::regprocedure AS firma FROM pg_proc
                     WHERE pronamespace = 'bananos'::regnamespace
                LOOP
                    EXECUTE format('ALTER FUNCTION %s SET search_path = public, pg_temp', v_objeto.firma);
                    EXECUTE format('REVOKE ALL ON FUNCTION %s FROM PUBLIC', v_objeto.firma);
                    FOR v_rol IN SELECT rolname FROM pg_roles WHERE rolname IN ('anon', 'authenticated')
                    LOOP
                        EXECUTE format('REVOKE ALL ON FUNCTION %s FROM %I', v_objeto.firma, v_rol);
                    END LOOP;
                    EXECUTE format('ALTER FUNCTION %s SET SCHEMA public', v_objeto.firma);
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
