<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\PedidoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Models\Adicion;
use App\Models\Pedido;
use App\Models\Sede;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class CocinaBaseDatosTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_solo_lista_pedidos_pagados_de_la_sede_por_orden_de_pago(): void
    {
        $sede = $this->crearSede();
        $segundo = $this->pedidoPagado($sede);
        $primero = $this->pedidoPagado($sede);
        $deOtraSede = $this->pedidoPagado($this->crearSede());
        $this->pedidoPagado($sede); // Sigue pendiente de pago: no se marcó como recibido.

        foreach ([$primero, $deOtraSede, $segundo] as $pedido) {
            $this->cambiarEstado($pedido, EstadoPedido::Recibido);
        }
        // El orden no depende del estado.
        $this->cambiarEstado($segundo, EstadoPedido::Preparacion);

        $this->assertSame(
            [$primero->id_pedido, $segundo->id_pedido],
            app(PedidoDAO::class)->listarParaCocina($sede->id_sede)->pluck('id_pedido')->all(),
        );
    }

    public function test_si_la_hora_de_pago_es_igual_ordena_por_id(): void
    {
        $sede = $this->crearSede();
        $primero = $this->pedidoPagado($sede);
        $segundo = $this->pedidoPagado($sede);
        $this->cambiarEstado($segundo, EstadoPedido::Recibido);
        $this->cambiarEstado($primero, EstadoPedido::Recibido);
        Pedido::whereKey([$primero->id_pedido, $segundo->id_pedido])
            ->update(['fecha_recibido' => '2026-11-30T10:00:00-05:00']);

        $this->assertSame(
            [$primero->id_pedido, $segundo->id_pedido],
            app(PedidoDAO::class)->listarParaCocina($sede->id_sede)->pluck('id_pedido')->all(),
        );
    }

    public function test_el_tablero_muestra_las_adiciones_y_no_los_datos_del_cliente(): void
    {
        $sede = $this->crearSede();
        $pedido = $this->pedidoPagado($sede, conMiel: true);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);

        $this->actingAs($this->crearUsuario(RolUsuario::Cocina, $sede))
            ->get(route('cocina.tablero'))
            ->assertOk()
            ->assertSee("Pedido #{$pedido->id_pedido}")
            ->assertSee('Miel de prueba')
            ->assertDontSee($pedido->total);
    }

    private function pedidoPagado(Sede $sede, bool $conMiel = false): Pedido
    {
        $pedido = $this->crearPedido(sede: $sede);
        $linea = $this->agregarLinea($pedido, $this->crearProducto());
        if ($conMiel) {
            $miel = Adicion::create(['nombre' => 'Miel de prueba', 'precio' => '1.50']);
            $linea->adiciones()->attach($miel->id_adicion);
        }
        $this->forzarTotales();
        $pedido->refresh();
        $this->crearPago($pedido, EstadoPago::Verificado);

        return $pedido;
    }
}
