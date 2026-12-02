<?php

namespace Tests\Unit\Operaciones;

use App\DAO\DTO\PasoPedido;
use App\Enums\EstadoPedido as Estado;
use App\Enums\TipoEntrega;
use App\Models\HistorialEstadoPedido;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/** No usa la base de datos. */
class PasoPedidoTest extends TestCase
{
    public function test_en_camino_solo_aparece_a_domicilio(): void
    {
        $this->assertSame(
            ['pendiente_pago', 'recibido', 'preparacion', 'listo', 'en_camino', 'entregado'],
            $this->estados($this->pedido(TipoEntrega::Domicilio, Estado::PendientePago)),
        );
        $this->assertSame(
            ['pendiente_pago', 'recibido', 'preparacion', 'listo', 'entregado'],
            $this->estados($this->pedido(TipoEntrega::Recojo, Estado::PendientePago)),
        );
    }

    public function test_ordena_por_id_historial_y_marca_el_estado_actual(): void
    {
        $pedido = $this->pedido(TipoEntrega::Recojo, Estado::PendientePago, Estado::Recibido, Estado::Preparacion);
        $pedido->setRelation('historial', $pedido->historial->reverse()->values());

        $this->assertSame(
            ['Completado', 'Completado', 'Estado actual', 'Pendiente', 'Pendiente'],
            array_map(fn (PasoPedido $paso) => $paso->situacion(), PasoPedido::lineaDeTiempo($pedido)),
        );
    }

    public function test_un_pedido_cancelado_no_muestra_pasos_pendientes(): void
    {
        $this->assertSame(
            ['pendiente_pago', 'cancelado'],
            $this->estados($this->pedido(TipoEntrega::Domicilio, Estado::PendientePago, Estado::Cancelado)),
        );
    }

    /** @return list<string> */
    private function estados(Pedido $pedido): array
    {
        return array_map(fn (PasoPedido $paso) => $paso->estado->value, PasoPedido::lineaDeTiempo($pedido));
    }

    private function pedido(TipoEntrega $tipo, Estado ...$estados): Pedido
    {
        $historial = new Collection;
        foreach (array_values($estados) as $i => $estado) {
            $historial->push((new HistorialEstadoPedido)->forceFill([
                'id_historial' => $i + 1,
                'estado_nuevo' => $estado,
                'fecha_cambio' => '2026-11-30 10:00:00',
            ]));
        }

        return (new Pedido)
            ->forceFill(['tipo_entrega' => $tipo, 'estado' => end($estados)])
            ->setRelation('historial', $historial);
    }
}
