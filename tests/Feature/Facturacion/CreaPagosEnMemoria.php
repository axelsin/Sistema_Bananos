<?php

namespace Tests\Feature\Facturacion;

use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\TipoComprobante;
use App\Enums\TipoEntrega;
use App\Models\Adicion;
use App\Models\Comprobante;
use App\Models\DetallePedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Pedidos, pagos y comprobantes que no se guardan, para las pruebas sin base de datos. */
trait CreaPagosEnMemoria
{
    /** @param array<string, mixed> $datos */
    protected function pedidoEnMemoria(array $datos = [], ?Pago $pago = null): Pedido
    {
        $pedido = (new Pedido)->forceFill($datos + [
            'id_pedido' => 5, 'id_usuario' => 1, 'id_sede' => 3,
            'estado' => EstadoPedido::PendientePago, 'tipo_entrega' => TipoEntrega::Recojo,
            'subtotal' => '29.00', 'costo_envio' => '0.00', 'total' => '29.00',
            'observaciones' => null, 'fecha_hora' => now(),
        ]);
        $pedido->exists = true;

        $sede = (new Sede)->forceFill(['id_sede' => 3, 'nombre' => 'Sede de prueba']);

        return $pedido->setRelations(['pago' => $pago, 'sede' => $sede, 'comprobante' => null]);
    }

    /** @param array<string, mixed> $datos */
    protected function pagoEnMemoria(MedioPago $medio, EstadoPago $estado = EstadoPago::Pendiente, array $datos = []): Pago
    {
        $pago = (new Pago)->forceFill($datos + [
            'id_pago' => 9, 'id_pedido' => 5, 'metodo' => $medio->metodo(), 'billetera' => $medio->billetera(),
            'referencia' => $medio->esBilletera() ? 'OP12345' : null, 'monto' => '29.00', 'estado' => $estado,
            'intento' => 1, 'motivo_rechazo' => null, 'tipo_comprobante' => TipoComprobante::Boleta,
            'doc_cliente' => null, 'razon_social' => null, 'fecha_pago' => now(),
            'fecha_verificacion' => null, 'fecha_reembolso' => null,
        ]);
        $pago->exists = true;

        return $pago->setRelation('verificador', null);
    }

    /** @param array<string, mixed> $datos */
    protected function comprobanteEnMemoria(array $datos = [], int $lineas = 1): Comprobante
    {
        $detalles = new Collection;
        for ($numero = 1; $numero <= $lineas; $numero++) {
            $adicion = (new Adicion)->forceFill(['nombre' => 'Nombre nuevo de la adición']);
            $adicion->setRelation('pivot', (new Pivot)->forceFill(['nombre' => 'Chía guardada', 'precio_unitario' => '1.00']));

            $detalles->push((new DetallePedido)->forceFill([
                'id_detalle' => $numero, 'nombre_producto' => 'Jugo guardado', 'cantidad' => 1,
                'precio_unitario' => '8.00', 'precio_adiciones' => '1.00', 'subtotal' => '9.00',
            ])->setRelations([
                'producto' => (new Producto)->forceFill(['nombre' => 'Nombre nuevo del producto']),
                'adiciones' => new Collection([$adicion]),
            ]));
        }

        $pedido = $this->pedidoEnMemoria(pago: $this->pagoEnMemoria(MedioPago::Yape, EstadoPago::Verificado));
        $comprobante = (new Comprobante)->forceFill($datos + [
            'id_pedido' => 5, 'tipo' => TipoComprobante::Boleta, 'serie' => 'DB01', 'numero' => 12,
            'doc_cliente' => null, 'razon_social' => null,
            'subtotal' => '24.58', 'igv' => '4.42', 'total' => '29.00',
            'fecha_emision' => '2026-11-30 23:30:00', 'anulado' => false, 'fecha_anulacion' => null,
        ]);
        $comprobante->exists = true;

        return $comprobante->setRelation('pedido', $pedido->setRelation('detalles', $detalles));
    }
}
