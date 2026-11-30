<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Models\Direccion;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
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
        return $this->transaccion(null, fn () => $this->insertar($datos, $rol, $idSede));
    }

    public function actualizar(int $idUsuario, array $datos): Usuario
    {
        return $this->transaccion(null, function () use ($idUsuario, $datos) {
            $usuario = Usuario::lockForUpdate()->findOrFail($idUsuario);
            $usuario->update($datos);

            return $usuario->refresh();
        });
    }

    public function registrarCliente(array $usuario, array $direccion): Usuario
    {
        return $this->conCorreoUnico(fn () => $this->transaccion(null, function () use ($usuario, $direccion) {
            $cliente = $this->insertar($usuario, RolUsuario::Cliente, null);

            $principal = new Direccion($direccion);
            $principal->id_usuario = $cliente->id_usuario;
            $principal->principal = true;
            $principal->save();

            return $cliente;
        }));
    }

    /** @param array<string, mixed> $datos */
    private function insertar(array $datos, RolUsuario $rol, ?int $idSede): Usuario
    {
        $usuario = new Usuario($datos);
        $usuario->rol = $rol;
        $usuario->id_sede = $idSede;
        $usuario->save();

        return $usuario->refresh();
    }

    /**
     * Va fuera de la transacción: cuando llega el error, PostgreSQL ya la deshizo.
     * El índice único decide, así que también cubre dos envíos a la vez.
     *
     * @template T
     *
     * @param  Closure(): T  $operacion
     * @return T
     */
    private function conCorreoUnico(Closure $operacion): mixed
    {
        try {
            return $operacion();
        } catch (UniqueConstraintViolationException $error) {
            // El detalle de PostgreSQL nombra el índice. No incluye la consulta SQL.
            if (str_contains((string) ($error->errorInfo[2] ?? ''), 'correo')) {
                throw new CorreoEnUsoException($error);
            }

            throw $error;
        }
    }
}
