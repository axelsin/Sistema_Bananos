<?php

namespace App\Support;

/**
 * Indica si la base configurada es local y exclusiva para pruebas.
 * APP_ENV=local no basta: puede estar apuntando al Supabase del equipo.
 */
final class BaseDePruebas
{
    public static function esSegura(): bool
    {
        return app()->environment('testing')
            && self::esLocal()
            && str_ends_with((string) (self::conexion()['database'] ?? ''), '_test');
    }

    /** PostgreSQL en este mismo equipo y sin DB_URL, que podría cambiar el servidor. */
    public static function esLocal(): bool
    {
        $conexion = self::conexion();

        return ($conexion['driver'] ?? null) === 'pgsql'
            && blank($conexion['url'] ?? null)
            && in_array($conexion['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true);
    }

    /** @return array<string, mixed> */
    private static function conexion(): array
    {
        return config('database.connections.'.config('database.default'), []);
    }
}
