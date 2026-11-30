<?php

namespace App\DAO\Contracts;

use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Models\Usuario;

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
}
