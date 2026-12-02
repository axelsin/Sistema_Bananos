<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\SedeDAO;
use App\DAO\DTO\RangoFechas;
use App\Enums\RolUsuario;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Mockery\MockInterface;
use Tests\Support\CreaPedidosEnMemoria;
use Tests\TestCase;

/** Historiales del cliente y del administrador. No usa la base de datos. */
class HistorialTest extends TestCase
{
    use CreaPedidosEnMemoria;

    private const FECHAS = ['desde' => '2026-11-01', 'hasta' => '2026-11-30'];

    private PedidoDAO&MockInterface $pedidos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pedidos = $this->mock(PedidoDAO::class);
        $this->mock(SedeDAO::class)->allows('listar')->andReturn(new Collection([$this->sedeEnMemoria()]));
    }

    public function test_cada_historial_acepta_solo_su_rol(): void
    {
        $this->pedidos->allows('historialDeUsuario')->andReturn($this->pagina());
        $this->pedidos->allows('historialGlobal')->andReturn($this->pagina());

        foreach ([
            'cliente.pedidos.index' => RolUsuario::Cliente,
            'gestion.pedidos.historial' => RolUsuario::Administrador,
        ] as $ruta => $permitido) {
            foreach (RolUsuario::cases() as $rol) {
                $this->actingAs($this->usuarioEnMemoria($rol))
                    ->get(route($ruta))
                    ->assertStatus($rol === $permitido ? 200 : 403);
            }
        }
    }

    public function test_el_cliente_filtra_solo_sus_pedidos(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente, ['id_usuario' => 20]));

        $this->pedidos->expects('historialDeUsuario')->with(20, $this->rango(null, null))->andReturn($this->pagina());
        $this->get(route('cliente.pedidos.index', ['desde' => '', 'hasta' => '', 'id_sede' => '']))
            ->assertOk()
            ->assertSee(['Pedido #10', 'S/ 29.00']);

        $this->pedidos->expects('historialDeUsuarioEnSede')
            ->with(20, 3, $this->rango('2026-11-01T00:00:00-05:00', '2026-12-01T00:00:00-05:00'))
            ->andReturn($this->pagina());
        $this->get(route('cliente.pedidos.index', self::FECHAS + ['id_sede' => 3, 'id_usuario' => 99]))->assertOk();
    }

    public function test_el_administrador_filtra_una_sede_o_todas(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
        $rango = fn () => $this->rango('2026-11-01T00:00:00-05:00', '2026-12-01T00:00:00-05:00');

        $this->pedidos->expects('historialGlobal')->with($rango())->andReturn($this->pagina());
        $this->get(route('gestion.pedidos.historial', self::FECHAS))->assertOk()->assertSee('Cliente Prueba');

        $this->pedidos->expects('historialDeSede')->with(3, $rango())->andReturn($this->pagina(45));
        $this->get(route('gestion.pedidos.historial', self::FECHAS + ['id_sede' => 3]))
            ->assertOk()
            ->assertSee('value="2026-11-30"', false)
            // Los filtros se conservan al cambiar de página.
            ->assertSee('desde=2026-11-01&hasta=2026-11-30&id_sede=3&page=2');
    }

    public function test_los_filtros_invalidos_vuelven_a_la_pagina_sin_filtros(): void
    {
        $this->pedidos->allows('historialDeUsuario')->andReturn($this->pagina());
        $this->pedidos->allows('historialGlobal')->andReturn($this->pagina());

        foreach ([
            'cliente.pedidos.index' => RolUsuario::Cliente,
            'gestion.pedidos.historial' => RolUsuario::Administrador,
        ] as $ruta => $rol) {
            $this->actingAs($this->usuarioEnMemoria($rol));

            foreach ([
                'desde' => ['desde' => '30/11/2026'],
                'hasta' => ['desde' => '2026-11-30', 'hasta' => '2026-11-29'],
                'id_sede' => ['id_sede' => ['3']],
            ] as $campo => $filtros) {
                $url = route($ruta, $filtros);
                $this->from($url)->get($url)->assertRedirect(route($ruta))->assertSessionHasErrors($campo);
                $this->get(route($ruta))->assertOk();
            }

            foreach (['0000-01-01', '9999-12-31', '2026-02-30'] as $fecha) {
                $this->getJson(route($ruta, ['desde' => $fecha]))->assertJsonValidationErrors('desde');
            }
        }
    }

    private function rango(?string $inicio, ?string $fin): mixed
    {
        return Mockery::on(fn (RangoFechas $rango) => $rango->inicio === $inicio && $rango->fin === $fin);
    }

    /** @return LengthAwarePaginator<int, Pedido> */
    private function pagina(int $total = 1): LengthAwarePaginator
    {
        return new LengthAwarePaginator([$this->pedidoEnMemoria()], $total, 20);
    }
}
