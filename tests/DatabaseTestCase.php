<?php

namespace Tests;

use App\Support\BaseDePruebas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;

/**
 * Base de las pruebas que usan PostgreSQL. SQLite no sirve: no tiene los enums ni los
 * triggers del sistema.
 *
 * Necesita una base local "bananos_test" con los datos de conexión de phpunit.xml.
 * Si no está disponible, las pruebas se omiten; eso NO significa que el SQL funcione.
 * Con BANANOS_EXIGIR_BD=1, fallan en lugar de omitirse.
 *
 * RefreshDatabase no hace commit, así que los triggers DEFERRED no se ejecutan solos:
 * usa forzarTotales() después de crear las líneas de un pedido.
 */
abstract class DatabaseTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    protected bool $dropTypes = true;

    /** Evita esperar otra vez en cada prueba si la primera no pudo conectarse. */
    private static bool $sinConexion = false;

    /** Se ejecuta antes de migrate:fresh, que borra las tablas. */
    protected function beforeRefreshingDatabase(): void
    {
        if (! BaseDePruebas::esSegura()) {
            throw new RuntimeException('Pruebas detenidas: la base configurada no es la base local de pruebas.');
        }

        if (self::$sinConexion) {
            $this->omitir();
        }

        try {
            $base = DB::scalar('SELECT current_database()');
        } catch (PDOException $error) {
            if (getenv('BANANOS_EXIGIR_BD') === '1') {
                throw $error;
            }
            self::$sinConexion = true;
            $this->omitir();
        }

        if ($base !== config('database.connections.pgsql.database')) {
            throw new RuntimeException("Pruebas detenidas: la conexión usa la base {$base}.");
        }

        // migrate:fresh no borra las funciones, y la migración 000700 las mueve entre esquemas.
        // Solo antes de la primera migración: este método se ejecuta en todas las pruebas.
        if (! RefreshDatabaseState::$migrated) {
            DB::unprepared('DROP SCHEMA IF EXISTS respaldo_public, bananos, laravel, public CASCADE; CREATE SCHEMA public;');
        }

        $this->artisan('bananos:preparar-esquemas')->assertSuccessful();
    }

    private function omitir(): never
    {
        $this->markTestSkipped('OMITIDA: no hay conexión con la base local bananos_test. El SQL no se ha probado.');
    }

    protected function forzarTotales(): void
    {
        DB::statement('SET CONSTRAINTS public.trg_detalle_recalcular IMMEDIATE');
        DB::statement('SET CONSTRAINTS public.trg_detalle_recalcular DEFERRED');
    }
}
