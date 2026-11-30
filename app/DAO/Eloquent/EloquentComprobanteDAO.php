<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\ComprobanteDAO;
use App\Enums\EstadoPago;
use App\Exceptions\ReglaNegocioException;
use App\Models\Comprobante;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\SerieComprobante;
use App\Models\Usuario;

class EloquentComprobanteDAO extends EloquentDAO implements ComprobanteDAO
{
    public function buscarPorPedido(int $idPedido): ?Comprobante
    {
        return Comprobante::where('id_pedido', $idPedido)->first();
    }

    public function buscarParaVer(int $idPedido, Usuario $usuario): ?Comprobante
    {
        $comprobante = Comprobante::with([
            'pedido.sede', 'pedido.pago', 'pedido.detalles.producto', 'pedido.detalles.adiciones',
        ])->where('id_pedido', $idPedido)->first();

        return $comprobante !== null && Comprobante::puedeVerlo($usuario, $comprobante->pedido)
            ? $comprobante
            : null;
    }

    public function emitir(int $idPedido): Comprobante
    {
        $this->exigirTransaccion();

        $existente = $this->bloquear($idPedido);
        if ($existente?->anulado) {
            throw new ReglaNegocioException("El comprobante del pedido #{$idPedido} está anulado.");
        }
        if ($existente !== null) {
            return $existente;
        }

        $pedido = Pedido::findOrFail($idPedido);
        $pago = Pago::where('id_pedido', $idPedido)->firstOrFail();
        if ($pago->estado !== EstadoPago::Verificado) {
            throw new ReglaNegocioException("El pago del pedido #{$idPedido} aún no está verificado.");
        }

        // Quien emite al mismo tiempo en esta serie espera aquí: los números no se repiten.
        $serie = SerieComprobante::where('id_sede', $pedido->id_sede ?? 0)
            ->where('tipo', $pago->tipo_comprobante)
            ->lockForUpdate()
            ->first();
        if ($serie === null) {
            throw new ReglaNegocioException('La sede no tiene una serie para emitir este comprobante.');
        }
        $serie->ultimo_numero++;
        $serie->save();

        $montos = Comprobante::desglosar($pedido->total);

        $comprobante = new Comprobante;
        $comprobante->id_pedido = $idPedido;
        $comprobante->tipo = $pago->tipo_comprobante;
        $comprobante->serie = $serie->serie;
        $comprobante->numero = $serie->ultimo_numero;
        $comprobante->doc_cliente = $pago->doc_cliente;
        $comprobante->razon_social = $pago->razon_social;
        $comprobante->subtotal = $montos['subtotal'];
        $comprobante->igv = $montos['igv'];
        $comprobante->total = $montos['total'];
        $comprobante->save();

        return $comprobante->refresh();
    }

    public function anularPorPedido(int $idPedido, int $idActor, string $motivo): ?Comprobante
    {
        $this->exigirTransaccion();

        $comprobante = $this->bloquear($idPedido);
        if ($comprobante === null || $comprobante->anulado) {
            return $comprobante;
        }

        $comprobante->anulado = true;
        $comprobante->fecha_anulacion = now();
        $comprobante->motivo_anulacion = $motivo;
        $comprobante->id_usuario_anulacion = $idActor;
        $comprobante->save();

        return $comprobante->refresh();
    }

    private function bloquear(int $idPedido): ?Comprobante
    {
        return Comprobante::where('id_pedido', $idPedido)->lockForUpdate()->first();
    }
}
