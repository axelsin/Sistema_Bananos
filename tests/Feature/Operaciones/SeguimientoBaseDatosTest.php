<?php

namespace Tests\Feature\Operaciones;

use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class SeguimientoBaseDatosTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_el_cliente_ve_su_pedido_y_otro_cliente_recibe_404(): void
    {
        $pedido = $this->crearPedidoConLinea();
        $this->crearPago($pedido, EstadoPago::Verificado);
        $cocinero = $this->crearUsuario(RolUsuario::Cocina, $this->crearSede());
        $cocinero->nombre = 'Cocinero Secreto';
        $cocinero->save();
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);
        $pedido->id_cocinero = $cocinero->id_usuario;
        $this->cambiarEstado($pedido, EstadoPedido::Preparacion);

        $pagina = route('cliente.pedidos.show', ['idPedido' => $pedido->id_pedido]);
        $estado = route('cliente.pedidos.estado', ['idPedido' => $pedido->id_pedido]);

        $this->actingAs($pedido->usuario()->first());
        $this->get($pagina)
            ->assertOk()
            ->assertSeeInOrder(['Pendiente de pago', 'Recibido', 'En preparación', 'Estado actual', 'Listo', 'Entregado'])
            ->assertDontSee('En camino')
            ->assertDontSee('Cocinero Secreto');
        $this->getJson($estado)->assertOk()->assertJson([
            'estado' => 'preparacion', 'estado_pago' => 'verificado', 'final' => false,
        ]);

        $this->actingAs($this->crearUsuario());
        $this->get($pagina)->assertNotFound();
        $this->getJson($estado)->assertNotFound();
        $this->postJson(route('cliente.pedidos.cancelar', ['idPedido' => $pedido->id_pedido]))->assertNotFound();
    }

    public function test_cada_cliente_solo_lee_y_marca_sus_notificaciones(): void
    {
        $pedido = $this->crearPedidoConLinea();
        $this->crearPago($pedido, EstadoPago::Verificado);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido, EstadoPedido::Preparacion);
        $aviso = $pedido->notificaciones()->orderByDesc('id_notificacion')->first();
        $nuevas = route('cliente.notificaciones.nuevas');
        $leida = route('cliente.notificaciones.leida', ['idNotificacion' => $aviso->id_notificacion]);

        $this->actingAs($this->crearUsuario());
        $this->getJson($nuevas)->assertOk()->assertExactJson(['no_leidas' => 0, 'items' => []]);
        $this->patchJson($leida)->assertNotFound();
        $this->assertFalse($aviso->refresh()->leida);

        $this->actingAs($pedido->usuario()->first());
        $this->getJson($nuevas)
            ->assertJsonPath('no_leidas', 2)
            ->assertJsonPath('items.0.id', $aviso->id_notificacion)
            ->assertJsonPath('items.0.estado', 'preparacion');
        $this->patchJson($leida)->assertOk();
        $this->getJson($nuevas)->assertJsonPath('no_leidas', 1)->assertJsonPath('items.0.estado', 'recibido');
        $this->get(route('cliente.notificaciones.index'))->assertOk()->assertSee($aviso->mensaje);
    }
}
