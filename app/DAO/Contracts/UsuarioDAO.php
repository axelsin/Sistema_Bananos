<?php

namespace App\DAO\Contracts;

use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Exceptions\Acceso\SedeNoDisponibleException;
use App\Exceptions\ReglaNegocioException;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

interface UsuarioDAO
{
    public function buscar(int $idUsuario): ?Usuario;

    public function buscarPorCorreo(string $correo): ?Usuario;

    /**
     * El rol y la sede se pasan aparte para que nunca salgan de un formulario público.
     * $datos['password_hash'] recibe la contraseña sin cifrar: el modelo la cifra.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos, RolUsuario $rol, ?int $idSede): Usuario;

    /**
     * No cambia el rol, la sede ni "activo".
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(int $idUsuario, array $datos): Usuario;

    /**
     * Crea un cliente y su dirección principal, o ninguno de los dos.
     *
     * @param  array<string, mixed>  $usuario
     * @param  array<string, mixed>  $direccion
     *
     * @throws CorreoEnUsoException
     */
    public function registrarCliente(array $usuario, array $direccion): Usuario;

    /**
     * Personal de todas las sedes, con su sede. Nunca incluye clientes.
     *
     * @param  array{texto?: ?string, rol?: ?string, id_sede?: int|string|null}  $filtros
     * @return LengthAwarePaginator<int, Usuario>
     */
    public function listarPersonal(array $filtros = [], int $porPagina = 20): LengthAwarePaginator;

    /** Devuelve null si no existe o es un cliente. */
    public function buscarPersonal(int $idUsuario): ?Usuario;

    /**
     * Este método y los dos siguientes comprueban, dentro de la transacción, que
     * $idActor todavía sea un administrador activo.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException|CorreoEnUsoException|SedeNoDisponibleException
     */
    public function crearPersonal(int $idActor, array $datos, RolUsuario $rol, ?int $idSede): Usuario;

    /**
     * Un administrador no puede cambiar su propio rol. No cambia "activo".
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws AuthorizationException|CorreoEnUsoException|SedeNoDisponibleException|ReglaNegocioException
     * @throws ModelNotFoundException si no existe o es un cliente
     */
    public function actualizarPersonal(int $idActor, int $idUsuario, array $datos, RolUsuario $rol, ?int $idSede): Usuario;

    /**
     * Un administrador no puede desactivar su propia cuenta. Repetir el cambio no tiene efecto.
     *
     * @throws AuthorizationException|ReglaNegocioException
     * @throws ModelNotFoundException si no existe o es un cliente
     */
    public function cambiarActivo(int $idActor, int $idUsuario, bool $activo): Usuario;
}
