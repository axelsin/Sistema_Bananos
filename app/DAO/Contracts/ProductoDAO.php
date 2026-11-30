<?php

namespace App\DAO\Contracts;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Collection;

interface ProductoDAO
{
    public function buscar(int $idProducto): ?Producto;

    /** @return Collection<int, Producto> */
    public function listar(?int $idCategoria = null): Collection;

    /** @param  array<string, mixed>  $datos */
    public function crear(array $datos): Producto;

    /** @param  array<string, mixed>  $datos */
    public function actualizar(int $idProducto, array $datos): Producto;
}
