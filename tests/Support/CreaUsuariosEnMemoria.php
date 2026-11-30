<?php

namespace Tests\Support;

use App\Enums\RolUsuario;
use App\Models\Usuario;

/** Usuarios que no se guardan, para las pruebas que no usan la base de datos. */
trait CreaUsuariosEnMemoria
{
    /** @param array<string, mixed> $datos */
    protected function usuarioEnMemoria(RolUsuario $rol, array $datos = []): Usuario
    {
        $usuario = new Usuario;
        $usuario->forceFill($datos + [
            'id_usuario' => 1,
            'nombre' => 'Usuario de prueba',
            'correo' => 'prueba@bananos.pe',
            'telefono' => null,
            'password_hash' => 'clave-de-prueba-1',
            'rol' => $rol,
            'id_sede' => $rol->requiereSede() ? 3 : null,
            'activo' => true,
        ]);
        $usuario->exists = true;

        return $usuario->syncOriginal();
    }
}
