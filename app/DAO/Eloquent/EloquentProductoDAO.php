<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\ProductoDAO;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Collection;

class EloquentProductoDAO extends EloquentDAO implements ProductoDAO
{
    public function buscar(int $idProducto): ?Producto
    {
        return Producto::with('categoria')->find($idProducto);
    }

    public function listar(?int $idCategoria = null): Collection
    {
        return Producto::with('categoria')
            ->when($idCategoria !== null, fn ($consulta) => $consulta->where('id_categoria', $idCategoria))
            ->orderBy('nombre')
            ->get();
    }

    public function crear(array $datos): Producto
    {
        return Producto::create($datos)->refresh();
    }

    public function actualizar(int $idProducto, array $datos): Producto
    {
        $producto = Producto::findOrFail($idProducto);
        $producto->update($datos);

        return $producto->refresh();
    }
}
