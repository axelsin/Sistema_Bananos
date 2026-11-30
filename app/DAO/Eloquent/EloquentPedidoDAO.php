<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\PedidoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Support\Str;

class EloquentPedidoDAO extends EloquentDAO implements PedidoDAO
{
    private const RELACIONES = [
        'usuario', 'sede', 'cocinero', 'repartidor',
        'detalles.producto', 'detalles.adiciones',
        'historial', 'pago', 'comprobante',
    ];

    /** Tamaño de pedido.motivo_cancelacion. */
    private const MAXIMO_MOTIVO = 200;

    public function buscar(int $idPedido): ?Pedido
    {
        return Pedido::with(self::RELACIONES)->find($idPedido);
    }

    public function buscarDeUsuario(int $idPedido, int $idUsuario): ?Pedido
    {
        return Pedido::with(self::RELACIONES)->where('id_usuario', $idUsuario)->find($idPedido);
    }

    public function marcarRecibido(int $idPedido, ?int $idActor): Pedido
    {
        $this->exigirTransaccion();

        return $this->transaccion($idActor, function () use ($idPedido) {
            $pedido = $this->bloquear($idPedido);
            if ($pedido->estado !== EstadoPedido::PendientePago) {
                throw new ReglaNegocioException("El pedido #{$idPedido} ya no está pendiente de pago.");
            }
            if ($this->bloquearPago($pedido)?->estado !== EstadoPago::Verificado) {
                throw new ReglaNegocioException("El pago del pedido #{$idPedido} aún no está verificado.");
            }

            $pedido->estado = EstadoPedido::Recibido;
            $pedido->save();

            return $pedido->refresh();
        });
    }

    public function cancelarReembolsado(int $idPedido, int $idActor, string $motivo): Pedido
    {
        $this->exigirTransaccion();

        return $this->transaccion($idActor, function () use ($idPedido, $motivo) {
            $pedido = $this->bloquear($idPedido);
            if (! in_array($pedido->estado, [EstadoPedido::PendientePago, EstadoPedido::Recibido], true)) {
                throw new ReglaNegocioException(
                    "El pedido #{$idPedido} no se puede cancelar: está en estado «{$pedido->estado->etiqueta()}»."
                );
            }
            if ($this->bloquearPago($pedido)?->estado !== EstadoPago::Reembolsado) {
                throw new ReglaNegocioException("Registra el reembolso del pedido #{$idPedido} antes de cancelarlo.");
            }

            return $this->guardarCancelacion($pedido, $motivo);
        });
    }

    /** Si el pedido no existe, la respuesta es 404. */
    private function bloquear(int $idPedido): Pedido
    {
        return Pedido::whereKey($idPedido)->lockForUpdate()->firstOrFail();
    }

    /** Se llama siempre después de bloquear el pedido. */
    private function bloquearPago(Pedido $pedido): ?Pago
    {
        return $pedido->pago()->lockForUpdate()->first();
    }

    private function guardarCancelacion(Pedido $pedido, ?string $motivo): Pedido
    {
        $motivo = Str::squish((string) $motivo);

        $pedido->estado = EstadoPedido::Cancelado;
        $pedido->motivo_cancelacion = $motivo === '' ? null : Str::substr($motivo, 0, self::MAXIMO_MOTIVO);
        $pedido->save();

        return $pedido->refresh();
    }
}
