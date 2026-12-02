<?php

namespace App\DAO\Contracts;

use App\Models\Comprobante;
use App\Models\Usuario;

interface ComprobanteDAO
{
    public function buscarPorPedido(int $idPedido): ?Comprobante;

    /** Incluye los datos que se muestran. Null si no existe o el usuario no puede verlo. */
    public function buscarParaVer(int $idPedido, Usuario $usuario): ?Comprobante;

    /**
     * Emite el comprobante con los datos guardados en el pago, que debe estar verificado.
     * Si ya existe uno activo, devuelve ese. Necesita una transacción abierta con el
     * pedido y el pago ya bloqueados.
     */
    public function emitir(int $idPedido): Comprobante;

    /**
     * Devuelve null si el pedido no tiene comprobante. Si ya estaba anulado, no cambia nada.
     * Necesita una transacción abierta con el pedido ya bloqueado.
     */
    public function anularPorPedido(int $idPedido, int $idActor, string $motivo): ?Comprobante;
}
