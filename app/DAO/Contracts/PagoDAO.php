<?php

namespace App\DAO\Contracts;

use App\Models\Pago;

interface PagoDAO
{
    public function buscarPorPedido(int $idPedido): ?Pago;
}
