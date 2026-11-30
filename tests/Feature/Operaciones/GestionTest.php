<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery\MockInterface;
use Tests\Support\CreaPedidosEnMemoria;
use Tests\TestCase;

/** Estados, gestión y reparto. No usa la base de datos. */
class GestionTest extends TestCase
{
    use CreaPedidosEnMemoria;

    private const CAMBIO = ['estado_actual' => 'recibido', 'estado_nuevo' => 'preparacion'];

    private PedidoDAO&MockInterface $pedidos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pedidos = $this->mock(PedidoDAO::class);
        $this->mock(SedeDAO::class)->allows('listar')->andReturn(new Collection([$this->sedeEnMemoria()]));
    }

    public function test_cada_pantalla_acepta_solo_sus_roles(): void
    {
        $this->pedidos->allows('listarGestionDeSede')->andReturn($this->pagina());
        $this->pedidos->allows('listarGestionGlobal')->andReturn($this->pagina());
        $this->pedidos->allows('listarPorRepartir')->andReturn(new Collection);
        $this->pedidos->allows('listarDeRepartidor')->andReturn(new Collection);

        $gestion = [RolUsuario::Caja, RolUsuario::Administrador];
        foreach ([
            'gestion.pedidos.index' => $gestion,
            'gestion.pedidos.tabla' => $gestion,
            'reparto.index' => [RolUsuario::Repartidor],
            'reparto.lista' => [RolUsuario::Repartidor],
        ] as $ruta => $permitidos) {
            foreach (RolUsuario::cases() as $rol) {
                $this->actingAs($this->usuarioEnMemoria($rol))
                    ->get(route($ruta))
                    ->assertStatus(in_array($rol, $permitidos, true) ? 200 : 403);
            }
        }

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente))
            ->patch(route('pedidos.estado.update', ['idPedido' => 10]), self::CAMBIO)
            ->assertForbidden();
    }

    public function test_solo_acepta_los_cuatro_estados_permitidos(): void
    {
        $this->pedidos->expects('cambiarEstado')->never();
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
        $url = route('pedidos.estado.update', ['idPedido' => 10]);

        foreach (['pendiente_pago', 'recibido', 'cancelado', 'otro', ['listo'], null] as $nuevo) {
            $this->patchJson($url, ['estado_actual' => 'recibido', 'estado_nuevo' => $nuevo])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('estado_nuevo');
        }
        $this->patchJson($url, ['estado_nuevo' => 'listo'])->assertJsonValidationErrors('estado_actual');
    }

    public function test_cambia_el_estado_y_avisa_si_ya_fue_actualizado(): void
    {
        $cocinero = $this->usuarioEnMemoria(RolUsuario::Cocina);
        $this->actingAs($cocinero);
        $url = route('pedidos.estado.update', ['idPedido' => 10]);

        $this->pedidos->expects('cambiarEstado')->twice()
            ->with(10, EstadoPedido::Recibido, EstadoPedido::Preparacion, $cocinero)
            ->andReturn($this->pedidoEnMemoria(['estado' => EstadoPedido::Preparacion]));
        $this->from('/cocina')->patch($url, self::CAMBIO)->assertRedirect('/cocina')->assertSessionHas('success');
        $this->patchJson($url, self::CAMBIO)->assertOk()->assertJson(['estado' => 'preparacion']);

        $this->pedidos->expects('cambiarEstado')->twice()
            ->andThrow(new ReglaNegocioException('El pedido ya fue actualizado'));
        $this->patchJson($url, self::CAMBIO)->assertConflict()->assertJson(['message' => 'El pedido ya fue actualizado']);
        $this->from('/cocina')->patch($url, self::CAMBIO)
            ->assertRedirect('/cocina')
            ->assertSessionHas('error', 'El pedido ya fue actualizado');
    }

    public function test_caja_siempre_usa_su_sede_y_el_administrador_puede_ver_todas(): void
    {
        $this->pedidos->expects('listarGestionDeSede')->with(3, null)->andReturn($this->pagina());
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Caja))
            ->get(route('gestion.pedidos.index', ['id_sede' => 9]))
            ->assertOk()
            ->assertDontSee('name="id_sede"', false);

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
        $this->pedidos->expects('listarGestionGlobal')->with(null)->andReturn($this->pagina());
        $this->get(route('gestion.pedidos.index'))->assertOk()->assertSee('name="id_sede"', false);

        $this->pedidos->expects('listarGestionDeSede')->with(9, EstadoPedido::Listo)->andReturn($this->pagina());
        $this->get(route('gestion.pedidos.tabla', ['id_sede' => 9, 'estado' => 'listo']))->assertOk();
    }

    public function test_un_filtro_invalido_no_crea_un_bucle_de_redirecciones(): void
    {
        $this->pedidos->allows('listarGestionGlobal')->andReturn($this->pagina());
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));

        $url = route('gestion.pedidos.index', ['estado' => ['x'], 'id_sede' => 'abc']);
        $this->from($url)->get($url)
            ->assertRedirect(route('gestion.pedidos.index'))
            ->assertSessionHasErrors(['estado', 'id_sede']);
        $this->get(route('gestion.pedidos.index'))->assertOk();
    }

    public function test_los_enlaces_de_la_tabla_abren_la_pagina_completa(): void
    {
        $pagina = new LengthAwarePaginator([$this->pedidoEnMemoria()], 45, 20, 1, ['path' => '/gestion/pedidos/tabla']);
        $this->pedidos->allows('listarGestionGlobal')->andReturn($pagina);

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador))
            ->get(route('gestion.pedidos.tabla', ['estado' => 'recibido']))
            ->assertOk()
            ->assertSee(route('gestion.pedidos.index').'?estado=recibido&page=2');
    }

    public function test_el_detalle_de_otra_sede_responde_404(): void
    {
        $this->pedidos->allows('buscar')->with(10)->andReturn($this->pedidoEnMemoria());
        $this->pedidos->allows('buscar')->with(11)->andReturnNull();

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Caja, ['id_sede' => 4]));
        $this->get(route('gestion.pedidos.show', ['idPedido' => 10]))->assertNotFound();

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Caja));
        $this->get(route('gestion.pedidos.show', ['idPedido' => 10]))
            ->assertOk()
            ->assertSee(['999888777', 'Jugo de papaya', 'S/ 29.00'])
            ->assertDontSee('Cancelar pedido');
        $this->get(route('gestion.pedidos.show', ['idPedido' => 11]))->assertNotFound();
    }

    public function test_el_personal_necesita_un_motivo_para_cancelar(): void
    {
        $caja = $this->usuarioEnMemoria(RolUsuario::Caja);
        $this->actingAs($caja);
        $url = route('gestion.pedidos.cancelar', ['idPedido' => 10]);

        foreach ([null, '   ', str_repeat('a', 201)] as $motivo) {
            $this->postJson($url, ['motivo' => $motivo])->assertJsonValidationErrors('motivo');
        }

        $this->pedidos->expects('cancelarPendiente')->with(10, 'Lo pidió el cliente', $caja)
            ->andReturn($this->pedidoEnMemoria());
        $this->post($url, ['motivo' => 'Lo pidió el cliente'])
            ->assertRedirect(route('gestion.pedidos.show', ['idPedido' => 10]))
            ->assertSessionHas('success');
    }

    public function test_el_repartidor_ve_el_telefono_solo_de_los_pedidos_que_lleva(): void
    {
        $datos = ['tipo_entrega' => TipoEntrega::Domicilio, 'direccion_entrega' => 'Calle 1'];
        $libre = $this->pedidoEnMemoria(['id_pedido' => 11, 'estado' => EstadoPedido::Listo] + $datos);
        $propio = $this->pedidoEnMemoria(['id_pedido' => 12, 'estado' => EstadoPedido::EnCamino, 'id_repartidor' => 1] + $datos);
        $this->pedidos->allows('listarPorRepartir')->with(3)->andReturn(new Collection([$libre]));
        $this->pedidos->expects('listarDeRepartidor')->andReturn(new Collection);
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Repartidor));

        $this->get(route('reparto.lista'))->assertOk()->assertSee('Salir a reparto')->assertDontSee('999888777');

        $this->pedidos->expects('listarDeRepartidor')->andReturn(new Collection([$propio]));
        $this->get(route('reparto.index'))
            ->assertOk()
            ->assertSee(['Pedido #12', '999888777', 'Marcar como entregado']);
    }

    /** @return LengthAwarePaginator<int, Pedido> */
    private function pagina(): LengthAwarePaginator
    {
        return new LengthAwarePaginator([$this->pedidoEnMemoria()], 1, 20);
    }
}
