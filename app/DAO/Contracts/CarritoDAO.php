<?php

namespace App\DAO\Contracts;

use App\Models\Carrito;

interface CarritoDAO
{
    /** Incluye la sede, los productos y las adiciones. */
    public function buscarActivo(int $idUsuario): ?Carrito;
}
