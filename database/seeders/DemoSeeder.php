<?php

namespace Database\Seeders;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Models\Sede;
use App\Support\BaseDePruebas;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Un usuario de demostración por rol, solo para una base local.
 * DatabaseSeeder no lo ejecuta. Para usarlo: php artisan db:seed --class=DemoSeeder
 * No cambia los usuarios que ya existen.
 */
class DemoSeeder extends Seeder
{
    public function run(UsuarioDAO $usuarios): void
    {
        $clave = (string) config('bananos.demo_password');

        self::comprobarEntorno($clave);

        $this->call(DatabaseSeeder::class);

        $idSede = Sede::where('activa', true)->orderBy('id_sede')->value('id_sede')
            ?? throw new RuntimeException('No hay ninguna sede activa.');

        $demo = [
            ['Administrador', 'admin@bananos.pe', '900000001', RolUsuario::Administrador],
            ['Cocina', 'cocina@bananos.pe', '900000002', RolUsuario::Cocina],
            ['Repartidor', 'reparto@bananos.pe', '900000003', RolUsuario::Repartidor],
            ['Cliente Demo', 'cliente@correo.com', '900000004', RolUsuario::Cliente],
            ['Caja', 'caja@bananos.pe', '900000005', RolUsuario::Caja],
        ];

        foreach ($demo as [$nombre, $correo, $telefono, $rol]) {
            if ($usuarios->buscarPorCorreo($correo) === null) {
                $usuarios->crear(
                    ['nombre' => $nombre, 'correo' => $correo, 'telefono' => $telefono, 'password_hash' => $clave],
                    $rol,
                    $rol->requiereSede() ? $idSede : null,
                );
            }
        }
    }

    /** APP_ENV=local no basta: puede estar apuntando al Supabase del equipo. */
    public static function comprobarEntorno(string $clave): void
    {
        if (! app()->environment('local', 'testing') || ! BaseDePruebas::esLocal()) {
            throw new RuntimeException('DemoSeeder solo funciona con una base de datos local.');
        }

        if (strlen($clave) < 12 || strlen($clave) > 72) {
            throw new RuntimeException('Define DEMO_USER_PASSWORD en .env con una contraseña de entre 12 y 72 caracteres.');
        }
    }
}
