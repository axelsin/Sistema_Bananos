<?php

namespace App\DAO\Contracts;

use App\Models\Direccion;
use Illuminate\Database\Eloquent\Collection;

interface DireccionDAO
{
    /** Devuelve null si la dirección no es de ese usuario. */
    public function buscarDeUsuario(int $idDireccion, int $idUsuario): ?Direccion;

    /** @return Collection<int, Direccion> */
    public function listarPorUsuario(int $idUsuario): Collection;

    /**
     * Si es principal, reemplaza a la anterior.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(int $idUsuario, array $datos, bool $principal = false): Direccion;
}
