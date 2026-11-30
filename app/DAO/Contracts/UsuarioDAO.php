<?php

namespace App\DAO\Contracts;

use App\Enums\RolUsuario;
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
}
