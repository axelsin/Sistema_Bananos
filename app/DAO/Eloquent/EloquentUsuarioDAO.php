<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Exceptions\Acceso\SedeNoDisponibleException;
use App\Exceptions\ReglaNegocioException;
use App\Models\Direccion;
use App\Models\Sede;
use App\Models\Usuario;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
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

    public function listarPersonal(array $filtros = [], int $porPagina = 20): LengthAwarePaginator
    {
        $texto = trim((string) ($filtros['texto'] ?? ''));

        return $this->personal()
            ->with('sede')
            ->when($texto !== '', function (Builder $consulta) use ($texto): void {
                // "%" y "_" se buscan como texto, no como comodines.
                $patron = '%'.addcslashes($texto, '\\%_').'%';
                $consulta->where(fn (Builder $grupo) => $grupo
                    ->whereLike('nombre', $patron)
                    ->orWhereLike('correo', $patron));
            })
            ->when($filtros['rol'] ?? null, fn (Builder $consulta, string $rol) => $consulta->where('rol', $rol))
            ->when($filtros['id_sede'] ?? null, fn (Builder $consulta, int|string $idSede) => $consulta->where('id_sede', $idSede))
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->orderBy('id_usuario')
            ->paginate($porPagina);
    }

    public function buscarPersonal(int $idUsuario): ?Usuario
    {
        return $this->personal()->with('sede')->find($idUsuario);
    }

    public function crearPersonal(int $idActor, array $datos, RolUsuario $rol, ?int $idSede): Usuario
    {
        return $this->conCorreoUnico(fn () => $this->transaccion($idActor, function () use ($idActor, $datos, $rol, $idSede) {
            $this->exigirRolDePersonal($rol);
            $this->bloquearAdministradores($idActor);

            return $this->insertar($datos, $rol, $this->sedePermitida($rol, $idSede));
        }));
    }

    public function actualizarPersonal(int $idActor, int $idUsuario, array $datos, RolUsuario $rol, ?int $idSede): Usuario
    {
        return $this->conCorreoUnico(fn () => $this->transaccion($idActor, function () use ($idActor, $idUsuario, $datos, $rol, $idSede) {
            $this->exigirRolDePersonal($rol);
            $this->bloquearAdministradores($idActor);
            $usuario = $this->personal()->lockForUpdate()->findOrFail($idUsuario);

            if ($usuario->id_usuario === $idActor && $usuario->rol !== $rol) {
                throw new ReglaNegocioException('No puedes cambiar tu propio rol.');
            }

            $usuario->fill($datos);
            $usuario->rol = $rol;
            $usuario->id_sede = $this->sedePermitida($rol, $idSede, $usuario->id_sede);
            $usuario->save();

            return $usuario->refresh();
        }));
    }

    public function cambiarActivo(int $idActor, int $idUsuario, bool $activo): Usuario
    {
        return $this->transaccion($idActor, function () use ($idActor, $idUsuario, $activo) {
            $this->bloquearAdministradores($idActor);
            $usuario = $this->personal()->lockForUpdate()->findOrFail($idUsuario);

            if ($usuario->id_usuario === $idActor && ! $activo) {
                throw new ReglaNegocioException('No puedes desactivar tu propia cuenta.');
            }

            $usuario->activo = $activo;
            $usuario->save();

            return $usuario->refresh();
        });
    }

    /** @return Builder<Usuario> */
    private function personal(): Builder
    {
        return Usuario::query()->where('rol', '<>', RolUsuario::Cliente);
    }

    /**
     * Bloquea a los administradores activos, siempre en el mismo orden, antes que a la
     * cuenta que se va a cambiar. Así, estos cambios se hacen de uno en uno.
     *
     * Siempre queda al menos un administrador activo: quien hace el cambio. Aquí se
     * comprueba que todavía lo sea, y no puede desactivarse ni cambiar su propio rol.
     */
    private function bloquearAdministradores(int $idActor): void
    {
        $administradores = Usuario::where('rol', RolUsuario::Administrador)
            ->where('activo', true)
            ->orderBy('id_usuario')
            ->lockForUpdate()
            ->get();

        if (! $administradores->contains('id_usuario', $idActor)) {
            throw new AuthorizationException('Tu cuenta ya no es de un administrador activo.');
        }
    }

    private function exigirRolDePersonal(RolUsuario $rol): void
    {
        if (! $rol->esPersonal()) {
            throw new ReglaNegocioException('Aquí solo se administran las cuentas del personal.');
        }
    }

    /** Una sede inactiva solo se acepta si la cuenta ya la tenía. El administrador no tiene sede. */
    private function sedePermitida(RolUsuario $rol, ?int $idSede, ?int $idSedeActual = null): ?int
    {
        if (! $rol->requiereSede()) {
            return null;
        }

        $permitida = $idSede !== null
            && ($idSede === $idSedeActual || Sede::where('id_sede', $idSede)->where('activa', true)->exists());

        return $permitida ? $idSede : throw new SedeNoDisponibleException;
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
