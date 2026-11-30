<?php

namespace App\DAO\Contracts;

use App\Models\Comprobante;

interface ComprobanteDAO
{
    public function buscarPorPedido(int $idPedido): ?Comprobante;
}
