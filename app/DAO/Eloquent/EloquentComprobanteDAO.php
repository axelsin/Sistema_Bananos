<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\ComprobanteDAO;
use App\Models\Comprobante;

class EloquentComprobanteDAO extends EloquentDAO implements ComprobanteDAO
{
    public function buscarPorPedido(int $idPedido): ?Comprobante
    {
        return Comprobante::where('id_pedido', $idPedido)->first();
    }
}
