<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Models\Usuario;
use Illuminate\Support\Str;

class EloquentUsuarioDAO extends EloquentDAO implements UsuarioDAO
{
    public function buscar(int $idUsuario): ?Usuario
    {
        return Usuario::with('sede')->find($idUsuario);
    }

    public function buscarPorCorreo(string $correo): ?Usuario
    {
        return Usuario::where('correo', Str::lower(trim($correo)))->first();
    }

    public function crear(array $datos, RolUsuario $rol, ?int $idSede): Usuario
    {
        return $this->transaccion(null, function () use ($datos, $rol, $idSede) {
            $usuario = new Usuario($datos);
            $usuario->rol = $rol;
            $usuario->id_sede = $idSede;
            $usuario->save();

            return $usuario->refresh();
        });
    }

    public function actualizar(int $idUsuario, array $datos): Usuario
    {
        return $this->transaccion(null, function () use ($idUsuario, $datos) {
            $usuario = Usuario::lockForUpdate()->findOrFail($idUsuario);
            $usuario->update($datos);

            return $usuario->refresh();
        });
    }
}
