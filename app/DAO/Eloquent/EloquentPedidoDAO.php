<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\PedidoDAO;
use App\Models\Pedido;

class EloquentPedidoDAO extends EloquentDAO implements PedidoDAO
{
    private const RELACIONES = [
        'usuario', 'sede', 'cocinero', 'repartidor',
        'detalles.producto', 'detalles.adiciones',
        'historial', 'pago', 'comprobante',
    ];

    public function buscar(int $idPedido): ?Pedido
    {
        return Pedido::with(self::RELACIONES)->find($idPedido);
    }

    public function buscarDeUsuario(int $idPedido, int $idUsuario): ?Pedido
    {
        return Pedido::with(self::RELACIONES)->where('id_usuario', $idUsuario)->find($idPedido);
    }
}
