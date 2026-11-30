<?php

namespace App\DAO\Contracts;

use App\Models\Pedido;

interface PedidoDAO
{
    /** No comprueba quién es el dueño: solo para personal autorizado. */
    public function buscar(int $idPedido): ?Pedido;

    /** Devuelve null si el pedido no es de ese usuario. */
    public function buscarDeUsuario(int $idPedido, int $idUsuario): ?Pedido;
}
