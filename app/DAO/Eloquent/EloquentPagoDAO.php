<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\PagoDAO;
use App\Models\Pago;

class EloquentPagoDAO extends EloquentDAO implements PagoDAO
{
    public function buscarPorPedido(int $idPedido): ?Pago
    {
        return Pago::with('verificador')->where('id_pedido', $idPedido)->first();
    }
}
