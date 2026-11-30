<?php

namespace App\DAO\Contracts;

use App\Models\Pedido;

interface PedidoDAO
{
    /** No comprueba quién es el dueño: solo para personal autorizado. */
    public function buscar(int $idPedido): ?Pedido;

    /** Devuelve null si el pedido no es de ese usuario. */
    public function buscarDeUsuario(int $idPedido, int $idUsuario): ?Pedido;

    /**
     * Pasa el pedido de pendiente_pago a recibido. Solo lo llama PagoDAO, dentro de su
     * transacción y después de verificar el pago. No cambia el stock.
     */
    public function marcarRecibido(int $idPedido, ?int $idActor): Pedido;

    /**
     * Cancela un pedido pendiente de pago o recibido. Solo lo llama PagoDAO, dentro de su
     * transacción y después de registrar el reembolso. No cambia el stock.
     */
    public function cancelarReembolsado(int $idPedido, int $idActor, string $motivo): Pedido;
}
