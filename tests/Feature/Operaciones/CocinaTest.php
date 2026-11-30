<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\RolUsuario;
use Illuminate\Database\Eloquent\Collection;
use Mockery\MockInterface;
use Tests\Support\CreaPedidosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class CocinaTest extends TestCase
{
    use CreaPedidosEnMemoria;

    private PedidoDAO&MockInterface $pedidos;

    private SedeDAO&MockInterface $sedes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pedidos = $this->mock(PedidoDAO::class);
        $this->sedes = $this->mock(SedeDAO::class);
    }

    public function test_solo_entran_cocina_y_el_administrador(): void
    {
        foreach ([RolUsuario::Cliente, RolUsuario::Caja, RolUsuario::Repartidor] as $rol) {
            $this->actingAs($this->usuarioEnMemoria($rol));
            $this->get(route('cocina.index'))->assertForbidden();
            $this->get(route('cocina.tablero', ['id_sede' => 3]))->assertForbidden();
        }
    }

    public function test_cocina_siempre_ve_su_sede_aunque_envie_otra(): void
    {
        $this->sedes->expects('buscar')->twice()->with(3)->andReturn($this->sedeEnMemoria());
        $this->pedidos->expects('listarParaCocina')->times(4)->with(3)->andReturn(new Collection);
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cocina));

        foreach (['9', 'abc'] as $otra) {
            $this->get(route('cocina.index', ['id_sede' => $otra]))
                ->assertOk()
                ->assertDontSee('name="id_sede"', false);
            $this->get(route('cocina.tablero', ['id_sede' => $otra]))->assertOk();
        }
    }

    public function test_el_administrador_elige_una_sede_antes_de_consultar(): void
    {
        $this->sedes->allows('listar')->andReturn(new Collection([$this->sedeEnMemoria()]));
        $this->sedes->allows('buscar')->with(3)->andReturn($this->sedeEnMemoria());
        $this->sedes->allows('buscar')->with(99)->andReturnNull();
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));

        // Sin sede no se consulta ningún pedido ni se actualiza la pantalla.
        $this->get(route('cocina.index'))->assertOk()->assertDontSee('window.sondear', false);
        $this->get(route('cocina.tablero'))->assertRedirect(route('cocina.index'));
        $this->getJson(route('cocina.tablero'))->assertUnprocessable();
        $this->get(route('cocina.index', ['id_sede' => 99]))->assertNotFound();

        $this->pedidos->expects('listarParaCocina')->with(3)->andReturn(new Collection);
        $this->get(route('cocina.index', ['id_sede' => 3]))->assertOk()->assertSee('window.sondear', false);
    }

    public function test_una_sede_invalida_vuelve_a_la_pagina_sin_filtros(): void
    {
        $this->sedes->allows('listar')->andReturn(new Collection);
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));

        $url = route('cocina.index', ['id_sede' => 'abc']);
        $this->from($url)->get($url)->assertRedirect(route('cocina.index'))->assertSessionHasErrors('id_sede');
        $this->get(route('cocina.index'))->assertOk();
    }

    public function test_muestra_la_personalizacion_sin_datos_de_contacto_ni_precios(): void
    {
        $pedido = $this->pedidoEnMemoria(['direccion_entrega' => 'Calle Privada 123']);
        $this->pedidos->expects('listarParaCocina')->andReturn(new Collection([$pedido]));

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cocina))
            ->get(route('cocina.tablero'))
            ->assertOk()
            ->assertSeeInOrder([
                'Recibido (1)', 'Pedido #10', '2 x Jugo de papaya', 'Poca azúcar', 'Leche:', 'Miel',
                'Sin hielo', 'Sin sorbete', 'En preparación (0)', 'Listo (0)',
            ])
            ->assertDontSee('999888777')
            ->assertDontSee('Calle Privada')
            ->assertDontSee('29.00')
            ->assertDontSee('25.00');
    }
}
