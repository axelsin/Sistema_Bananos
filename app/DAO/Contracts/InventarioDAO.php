<?php

namespace App\DAO\Contracts;

use App\Models\Inventario;
use Illuminate\Database\Eloquent\Collection;

interface InventarioDAO
{
    /** Si no existe la fila (null), el stock es 0. */
    public function buscar(int $idSede, int $idProducto): ?Inventario;

    /**
     * Solo incluye los productos que ya tienen fila en esa sede.
     *
     * @return Collection<int, Inventario>
     */
    public function listarPorSede(int $idSede): Collection;
}
