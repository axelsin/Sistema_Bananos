<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\CarritoDAO;
use App\Models\Carrito;

class EloquentCarritoDAO extends EloquentDAO implements CarritoDAO
{
    public function buscarActivo(int $idUsuario): ?Carrito
    {
        return Carrito::with(['sede', 'detalles.producto.categoria', 'detalles.adiciones'])
            ->where('id_usuario', $idUsuario)
            ->where('activo', true)
            ->first();
    }
}
