<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\InventarioDAO;
use App\Models\Inventario;
use Illuminate\Database\Eloquent\Collection;

class EloquentInventarioDAO extends EloquentDAO implements InventarioDAO
{
    public function buscar(int $idSede, int $idProducto): ?Inventario
    {
        return Inventario::where('id_sede', $idSede)->where('id_producto', $idProducto)->first();
    }

    public function listarPorSede(int $idSede): Collection
    {
        return Inventario::with('producto.categoria')
            ->where('id_sede', $idSede)
            ->orderBy('id_producto')
            ->get();
    }
}
