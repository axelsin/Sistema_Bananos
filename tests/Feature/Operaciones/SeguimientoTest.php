<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\NotificacionDAO;
use App\DAO\Contracts\PedidoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Models\Comprobante;
use App\Models\Notificacion;
use App\Models\Pago;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\Support\CreaPedidosEnMemoria;
use Tests\TestCase;

/** Seguimiento y notificaciones del cliente. No usa la base de datos. */
class SeguimientoTest extends TestCase
{
    use CreaPedidosEnMemoria;

    private PedidoDAO&MockInterface $pedidos;

    private NotificacionDAO&MockInterface $notificaciones;

    private Usuario $cliente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pedidos = $this->mock(PedidoDAO::class);
        $this->notificaciones = $this->mock(NotificacionDAO::class);
        $this->cliente = $this->usuarioEnMemoria(RolUsuario::Cliente, ['id_usuario' => 20]);
        $this->actingAs($this->cliente);
    }

    public function test_el_personal_no_entra_a_las_paginas_del_cliente(): void
    {
        foreach ([RolUsuario::Caja, RolUsuario::Cocina, RolUsuario::Repartidor, RolUsuario::Administrador] as $rol) {
            $this->actingAs($this->usuarioEnMemoria($rol));
            $this->get(route('cliente.pedidos.show', ['idPedido' => 10]))->assertForbidden();
            $this->getJson(route('cliente.pedidos.estado', ['idPedido' => 10]))->assertForbidden();
            $this->post(route('cliente.pedidos.cancelar', ['idPedido' => 10]))->assertForbidden();
            $this->get(route('cliente.notificaciones.index'))->assertForbidden();
            $this->getJson(route('cliente.notificaciones.nuevas'))->assertForbidden();
        }
    }

    public function test_lo_que_es_de_otro_cliente_responde_404(): void
    {
        $this->pedidos->expects('buscarDeUsuario')->with(10, 20)->andReturnNull();
        $this->pedidos->expects('buscarEstadoDeUsuario')->with(10, 20)->andReturnNull();
        $this->notificaciones->expects('marcarLeida')->with(5, 20)->andReturnFalse();

        $this->get(route('cliente.pedidos.show', ['idPedido' => 10]))->assertNotFound();
        $this->getJson(route('cliente.pedidos.estado', ['idPedido' => 10]))->assertNotFound();
        $this->patch(route('cliente.notificaciones.leida', ['idNotificacion' => 5]))->assertNotFound();
    }

    public function test_el_seguimiento_no_muestra_al_personal_y_solo_consulta_si_no_termino(): void
    {
        $pedido = $this->pedidoEnMemoria(['tipo_entrega' => TipoEntrega::Domicilio]);
        $pedido->setRelation('cocinero', $this->usuarioEnMemoria(RolUsuario::Cocina, ['nombre' => 'Cocinero Secreto']));
        $pedido->historial->first()->setRelation('usuario', $this->usuarioEnMemoria(RolUsuario::Caja, ['nombre' => 'Cajera Secreta']));
        $this->pedidos->expects('buscarDeUsuario')->andReturn($pedido);

        $this->verPedido()
            ->assertSeeInOrder(['Recibido', 'Estado actual', 'En preparación', 'Listo', 'En camino', 'Entregado'])
            ->assertSee('intervalo: 5000', false)
            ->assertDontSee('Secreto')
            ->assertDontSee('Secreta')
            ->assertDontSee('Cancelar pedido');

        $this->pedidos->expects('buscarDeUsuario')->andReturn($this->pedidoEnMemoria([
            'estado' => EstadoPedido::Cancelado, 'motivo_cancelacion' => 'Ya no lo necesito',
        ]));
        $this->verPedido()
            ->assertSee(['Este pedido fue cancelado.', 'Ya no lo necesito'])
            ->assertDontSee('En camino')
            ->assertDontSee('intervalo: 5000', false);
    }

    public function test_un_pedido_pendiente_explica_el_estado_del_pago(): void
    {
        $this->registrarRutasDePago();

        foreach ([
            [null, 'Registra tu pago', true],
            [$this->pago(MetodoPago::BilleteraDigital, EstadoPago::Pendiente), 'Estamos revisando tu pago', false],
            [$this->pago(MetodoPago::BilleteraDigital, EstadoPago::Rechazado), 'El monto no coincide', true],
            [$this->pago(MetodoPago::Efectivo, EstadoPago::Pendiente), 'Paga en el local', true],
        ] as [$pago, $texto, $puedeCancelar]) {
            $pedido = $this->pedidoEnMemoria(['estado' => EstadoPedido::PendientePago])->setRelation('pago', $pago);
            $this->pedidos->expects('buscarDeUsuario')->andReturn($pedido);

            $respuesta = $this->verPedido()
                ->assertSee(['Pendiente de pago.', $texto])
                ->assertSee(route('pagos.mostrar', ['idPedido' => 10]));
            $puedeCancelar
                ? $respuesta->assertSee('Cancelar pedido')
                : $respuesta->assertDontSee('Cancelar pedido');
        }
    }

    public function test_enlaza_el_comprobante_solo_si_existe(): void
    {
        $this->registrarRutasDePago();
        $enlace = route('comprobantes.mostrar', ['idPedido' => 10]);

        $this->pedidos->expects('buscarDeUsuario')->andReturn($this->pedidoEnMemoria());
        $this->verPedido()->assertDontSee($enlace);

        $this->pedidos->expects('buscarDeUsuario')
            ->andReturn($this->pedidoEnMemoria()->setRelation('comprobante', new Comprobante));
        $this->verPedido()->assertSee($enlace)->assertDontSee(route('pagos.mostrar', ['idPedido' => 10]));
    }

    public function test_el_estado_en_json_tiene_la_forma_esperada(): void
    {
        $pedido = $this->pedidoEnMemoria(['estado' => EstadoPedido::Entregado])
            ->setRelation('pago', $this->pago(MetodoPago::Efectivo, EstadoPago::Verificado));
        $this->pedidos->expects('buscarEstadoDeUsuario')->with(10, 20)->andReturn($pedido);

        $this->getJson(route('cliente.pedidos.estado', ['idPedido' => 10]))->assertOk()->assertExactJson([
            'estado' => 'entregado', 'etiqueta' => 'Entregado', 'estado_pago' => 'verificado', 'final' => true,
        ]);
    }

    public function test_el_cliente_puede_cancelar_sin_indicar_un_motivo(): void
    {
        $url = route('cliente.pedidos.cancelar', ['idPedido' => 10]);
        $this->postJson($url, ['motivo' => str_repeat('a', 201)])->assertJsonValidationErrors('motivo');

        $this->pedidos->expects('cancelarPendiente')->twice()->with(10, null, $this->cliente)
            ->andReturn($this->pedidoEnMemoria());
        foreach ([[], ['motivo' => '  ']] as $datos) {
            $this->post($url, $datos)
                ->assertRedirect(route('cliente.pedidos.show', ['idPedido' => 10]))
                ->assertSessionHas('success');
        }
    }

    public function test_las_notificaciones_nuevas_tienen_la_forma_esperada(): void
    {
        $this->notificaciones->expects('contarNoLeidas')->with(20)->andReturn(12);
        $this->notificaciones->expects('listarNoLeidas')->with(20)->andReturn(new Collection([
            $this->notificacion(),
            $this->notificacion(['id_notificacion' => 4, 'estado' => null, 'id_pedido' => null]),
        ]));

        $this->getJson(route('cliente.notificaciones.nuevas'))->assertOk()->assertExactJson([
            'no_leidas' => 12,
            'items' => [
                ['id' => 5, 'mensaje' => '<b>Listo</b>', 'estado' => 'listo', 'id_pedido' => 10],
                ['id' => 4, 'mensaje' => '<b>Listo</b>', 'estado' => null, 'id_pedido' => null],
            ],
        ]);
    }

    public function test_muestra_las_notificaciones_y_permite_marcarlas_como_leidas(): void
    {
        $this->notificaciones->expects('listarPorUsuario')->with(20)
            ->andReturn(new LengthAwarePaginator([$this->notificacion()], 1, 20));
        $this->get(route('cliente.notificaciones.index'))
            ->assertOk()
            ->assertSee(['Nueva', '<b>Listo</b>', 'Ver pedido #10', 'Marcar como leída']);

        $this->notificaciones->expects('marcarLeida')->with(5, 20)->andReturnTrue();
        $this->from('/notificaciones')
            ->patch(route('cliente.notificaciones.leida', ['idNotificacion' => 5]))
            ->assertRedirect('/notificaciones');
    }

    private function verPedido(): TestResponse
    {
        return $this->get(route('cliente.pedidos.show', ['idPedido' => 10]))->assertOk();
    }

    private function pago(MetodoPago $metodo, EstadoPago $estado): Pago
    {
        return (new Pago)->forceFill([
            'metodo' => $metodo, 'estado' => $estado, 'motivo_rechazo' => 'El monto no coincide', 'referencia' => null,
        ]);
    }

    /** @param array<string, mixed> $datos */
    private function notificacion(array $datos = []): Notificacion
    {
        return (new Notificacion)->forceFill($datos + [
            'id_notificacion' => 5,
            'id_pedido' => 10,
            'mensaje' => '<b>Listo</b>',
            'estado' => EstadoPedido::Listo,
            'leida' => false,
            'fecha_envio' => '2026-11-30 10:00:00',
        ]);
    }

    /** Son del módulo de facturación, que puede no estar todavía. */
    private function registrarRutasDePago(): void
    {
        foreach (['pagos.mostrar' => '/prueba-pago', 'comprobantes.mostrar' => '/prueba-comprobante'] as $nombre => $uri) {
            if (! Route::has($nombre)) {
                Route::get($uri.'/{idPedido}', fn () => '')->name($nombre);
            }
        }
        Route::getRoutes()->refreshNameLookups();
    }
}
