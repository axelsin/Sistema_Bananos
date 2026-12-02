<?php

namespace Tests\Support;

use App\Enums\EstadoPedido;
use App\Enums\NivelAzucar;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Enums\TipoLeche;
use App\Models\Adicion;
use App\Models\DetallePedido;
use App\Models\HistorialEstadoPedido;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;

/** Pedidos que no se guardan, para probar las pantallas sin base de datos. */
trait CreaPedidosEnMemoria
{
    use CreaUsuariosEnMemoria;

    protected function sedeEnMemoria(int $idSede = 3): Sede
    {
        return (new Sede)->forceFill(['id_sede' => $idSede, 'nombre' => "Sede {$idSede}"]);
    }

    /** @param array<string, mixed> $datos */
    protected function pedidoEnMemoria(array $datos = []): Pedido
    {
        $pedido = (new Pedido)->forceFill($datos + [
            'id_pedido' => 10,
            'id_usuario' => 20,
            'id_sede' => 3,
            'id_cocinero' => null,
            'id_repartidor' => null,
            'estado' => EstadoPedido::Recibido,
            'tipo_entrega' => TipoEntrega::Recojo,
            'direccion_entrega' => null,
            'observaciones' => 'Sin sorbete',
            'motivo_cancelacion' => null,
            'subtotal' => '25.00',
            'costo_envio' => '4.00',
            'total' => '29.00',
            'fecha_hora' => '2026-11-30 10:00:00',
            'fecha_recibido' => '2026-11-30 10:05:00',
            'fecha_listo' => null,
            'fecha_entrega' => null,
        ]);

        $miel = (new Adicion)->forceFill(['id_adicion' => 1]);
        $miel->setRelation('pivot', $miel->newPivot(
            new DetallePedido, ['nombre' => 'Miel'], 'detalle_pedido_adicion', true,
        ));

        $detalle = (new DetallePedido)->forceFill([
            'id_detalle' => 1,
            'cantidad' => 2,
            'nombre_producto' => 'Jugo de papaya',
            'nivel_azucar' => NivelAzucar::Poca,
            'tipo_leche' => TipoLeche::Vegetal,
            'observacion' => 'Sin hielo',
            'subtotal' => '25.00',
        ])->setRelations([
            'producto' => (new Producto)->forceFill(['nombre' => 'Nombre nuevo']),
            'adiciones' => new Collection([$miel]),
        ]);

        $cambio = (new HistorialEstadoPedido)->forceFill([
            'id_historial' => 1,
            'estado_nuevo' => $pedido->estado,
            'fecha_cambio' => '2026-11-30 10:05:00',
        ])->setRelation('usuario', null);

        return $pedido->setRelations([
            'detalles' => new Collection([$detalle]),
            'usuario' => $this->usuarioEnMemoria(RolUsuario::Cliente, [
                'id_usuario' => 20, 'nombre' => 'Cliente Prueba', 'telefono' => '999888777',
            ]),
            'sede' => $this->sedeEnMemoria(),
            'cocinero' => null,
            'repartidor' => null,
            'pago' => null,
            'comprobante' => null,
            'historial' => new Collection([$cambio]),
        ]);
    }
}
