<?php

namespace Tests\Feature\Facturacion;

use App\DAO\Contracts\PagoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Exceptions\ReglaNegocioException;
use App\Models\HistorialPago;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class CajaTest extends TestCase
{
    use CreaPagosEnMemoria;
    use CreaUsuariosEnMemoria;

    private MockInterface $pagos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pagos = $this->mock(PagoDAO::class);
    }

    public function test_solo_entran_caja_y_el_administrador(): void
    {
        $rutas = [
            ['get', '/caja/pagos'], ['get', '/caja/pagos/9'], ['post', '/caja/pedidos/5/cobro'],
            ['post', '/caja/pagos/9/verificar'], ['post', '/caja/pagos/9/rechazar'],
        ];

        foreach ($rutas as [$metodo, $ruta]) {
            $this->{$metodo}($ruta)->assertRedirect(route('login'));
        }
        foreach ([RolUsuario::Cliente, RolUsuario::Cocina, RolUsuario::Repartidor] as $rol) {
            $this->entrar($rol);
            foreach ($rutas as [$metodo, $ruta]) {
                $this->{$metodo}($ruta)->assertForbidden();
            }
        }
    }

    public function test_una_cuenta_de_caja_sin_sede_no_entra(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Caja, ['id_sede' => null]))
            ->get('/caja/pagos')->assertForbidden();
    }

    public function test_la_lista_permite_cobrar_solo_si_el_pedido_se_puede_pagar_en_el_local(): void
    {
        $this->listar([
            $this->pedido(['id_pedido' => 5]),
            $this->pedido(['id_pedido' => 6, 'tipo_entrega' => TipoEntrega::Domicilio]),
            $this->pedido(['id_pedido' => 7, 'estado' => EstadoPedido::Cancelado]),
        ]);

        $this->entrar()->get('/caja/pagos')
            ->assertOk()
            ->assertSee(route('caja.pagos.registrar', 5))
            ->assertDontSee(route('caja.pagos.registrar', 6))
            ->assertDontSee(route('caja.pagos.registrar', 7))
            ->assertSee('El cliente debe pagar con Yape o Plin')
            ->assertSee('name="intento" value="0"', false)
            ->assertDontSee('id="id_sede"', false);
    }

    public function test_el_administrador_filtra_por_sede(): void
    {
        $sede = (new Sede)->forceFill(['id_sede' => 3, 'nombre' => 'Sede Centro']);
        $this->mock(SedeDAO::class)->shouldReceive('listar')->once()->andReturn(new Collection([$sede]));
        $this->listar([], ['estado' => 'pendiente', 'id_sede' => '3']);

        $this->entrar(RolUsuario::Administrador)->get('/caja/pagos?estado=pendiente&id_sede=3&otro=1')
            ->assertOk()
            ->assertSee('Sede Centro');
    }

    public function test_un_filtro_invalido_vuelve_a_la_lista_sin_filtros(): void
    {
        $this->entrar()->get('/caja/pagos?estado=todos')->assertRedirect(route('caja.pagos.index'));
        $this->entrar()->get('/caja/pagos?id_sede=abc')->assertRedirect(route('caja.pagos.index'));
    }

    public function test_el_detalle_muestra_el_historial_y_avisa_si_se_repite_la_operacion(): void
    {
        $this->mostrar($this->pagoEnMemoria(MedioPago::Yape), repetida: true);

        $this->entrar()->get('/caja/pagos/9')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('también aparece en otro pago')
            ->assertSee(route('caja.pagos.verificar', 9))
            ->assertSee(route('caja.pagos.rechazar', 9))
            ->assertSeeInOrder(['Historial', 'Pendiente', 'Yape', 'OP12345', 'Usuario de prueba'])
            // El POS es solo para tarjetas, y una billetera en revisión no se cambia.
            ->assertDontSee('name="referencia"', false)
            ->assertDontSee(route('caja.pagos.registrar', 5));
    }

    public function test_al_confirmar_una_tarjeta_se_pide_la_referencia_del_pos(): void
    {
        $this->mostrar($this->pagoEnMemoria(MedioPago::Tarjeta));

        $this->entrar()->get('/caja/pagos/9')
            ->assertSee('Referencia de la operación del POS')
            ->assertSee(route('caja.pagos.registrar', 5));
    }

    #[DataProvider('mediosDeCaja')]
    public function test_el_pago_pendiente_de_un_pedido_cancelado_no_tiene_botones(MedioPago $medio): void
    {
        $this->mostrar($this->pagoEnMemoria($medio), ['estado' => EstadoPedido::Cancelado]);

        $this->entrar()->get('/caja/pagos/9')
            ->assertOk()
            ->assertSee('Pedido cancelado')
            ->assertDontSee(route('caja.pagos.verificar', 9))
            ->assertDontSee(route('caja.pagos.rechazar', 9))
            ->assertDontSee(route('caja.pagos.registrar', 5));
    }

    /** @return array<string, array{MedioPago}> */
    public static function mediosDeCaja(): array
    {
        return ['efectivo' => [MedioPago::Efectivo], 'tarjeta' => [MedioPago::Tarjeta]];
    }

    public function test_un_pago_de_otra_sede_no_existe(): void
    {
        $this->pagos->shouldReceive('buscarParaCaja')->once()->andReturnNull();

        $this->entrar()->get('/caja/pagos/9')->assertNotFound();
    }

    public function test_registra_un_cobro_con_el_intento_visto(): void
    {
        $this->pagos->shouldReceive('registrarCobro')->once()
            ->with(5, 0, ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta', 'doc_cliente' => '12345678'], $this->esCajero())
            ->andReturn($this->pagoEnMemoria(MedioPago::Efectivo));

        $this->entrar()->post('/caja/pedidos/5/cobro', [
            'intento' => '0', 'medio' => 'efectivo', 'tipo_comprobante' => 'boleta',
            'doc_cliente' => '12345678', 'referencia' => 'NO-SE-USA', 'estado' => 'verificado',
        ])->assertRedirect(route('caja.pagos.mostrar', 9));
    }

    public function test_confirma_con_la_referencia_normalizada(): void
    {
        $this->pagos->shouldReceive('confirmar')->once()
            ->with(9, 2, 'POS-1234', $this->esCajero())
            ->andReturn($this->comprobanteEnMemoria());

        $this->entrar()->post('/caja/pagos/9/verificar', ['intento' => '2', 'referencia' => ' pos-1234 '])
            ->assertRedirect(route('caja.pagos.mostrar', 9))
            ->assertSessionHas('success', fn (string $texto) => str_contains($texto, 'DB01-00000012'));
    }

    public function test_rechaza_con_un_motivo(): void
    {
        $this->pagos->shouldReceive('rechazar')->once()
            ->with(9, 1, 'La operación no existe', $this->esCajero())
            ->andReturn($this->pagoEnMemoria(MedioPago::Yape, EstadoPago::Rechazado));

        $this->entrar()->post('/caja/pagos/9/rechazar', ['intento' => 1, 'motivo' => '  La operación  no existe '])
            ->assertRedirect(route('caja.pagos.mostrar', 9));
    }

    public function test_muestra_la_regla_que_no_se_cumple(): void
    {
        $this->pagos->shouldReceive('confirmar')->once()->andThrow(new ReglaNegocioException('El pago sigue pendiente.'));

        $this->entrar()->from('/caja/pagos/9')->post('/caja/pagos/9/verificar', ['intento' => 1])
            ->assertRedirect('/caja/pagos/9')
            ->assertSessionHas('error', 'El pago sigue pendiente.');
    }

    /** @param array<string, mixed> $datos */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos_y_no_los_guarda_en_la_sesion(string $ruta, array $datos, string $campo): void
    {
        $this->entrar()->from('/caja/pagos/9')->post($ruta, $datos)
            ->assertRedirect('/caja/pagos/9')
            ->assertSessionHasErrors($campo);

        $this->assertStringNotContainsString('4111', json_encode(session()->all()));
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function datosInvalidos(): array
    {
        $cobro = ['intento' => 0, 'medio' => 'efectivo', 'tipo_comprobante' => 'boleta'];

        return [
            'cobro con billetera' => ['/caja/pedidos/5/cobro', ['medio' => 'yape'] + $cobro, 'medio'],
            'cobro sin intento' => ['/caja/pedidos/5/cobro', ['intento' => ''] + $cobro, 'intento'],
            'confirmar sin intento' => ['/caja/pagos/9/verificar', [], 'intento'],
            'tarjeta en la referencia' => ['/caja/pagos/9/verificar', ['intento' => 1, 'referencia' => '4111111111111111'], 'referencia'],
            'rechazar sin motivo' => ['/caja/pagos/9/rechazar', ['intento' => 1], 'motivo'],
            'motivo corto' => ['/caja/pagos/9/rechazar', ['intento' => 1, 'motivo' => ' no   '], 'motivo'],
            'motivo largo' => ['/caja/pagos/9/rechazar', ['intento' => 1, 'motivo' => str_repeat('a', 151)], 'motivo'],
            'tarjeta en el motivo' => ['/caja/pagos/9/rechazar', ['intento' => 1, 'motivo' => 'Tarjeta 4111 1111 1111 1111'], 'motivo'],
        ];
    }

    private function entrar(RolUsuario $rol = RolUsuario::Caja): static
    {
        return $this->actingAs($this->usuarioEnMemoria($rol));
    }

    private function esCajero(): mixed
    {
        return \Mockery::on(fn (Usuario $usuario) => $usuario->rol === RolUsuario::Caja && $usuario->id_sede === 3);
    }

    /** @param array<string, mixed> $datos */
    private function pedido(array $datos, ?Pago $pago = null): Pedido
    {
        return $this->pedidoEnMemoria($datos, $pago)->setRelation('usuario', $this->usuarioEnMemoria(RolUsuario::Cliente));
    }

    /**
     * @param  list<Pedido>  $pedidos
     * @param  array<string, string>  $filtros
     */
    private function listar(array $pedidos, array $filtros = []): void
    {
        $this->pagos->shouldReceive('listarParaCaja')->once()
            ->with(\Mockery::type(Usuario::class), $filtros)
            ->andReturn(new LengthAwarePaginator($pedidos, count($pedidos), 20));
    }

    /** @param array<string, mixed> $datosPedido */
    private function mostrar(Pago $pago, array $datosPedido = [], bool $repetida = false): void
    {
        $fila = (new HistorialPago)->forceFill([
            'estado_anterior' => null, 'estado_nuevo' => $pago->estado, 'intento' => 1,
            'metodo' => $pago->metodo, 'billetera' => $pago->billetera,
            'referencia' => $pago->referencia, 'motivo' => null, 'fecha_cambio' => now(),
        ])->setRelation('usuario', $this->usuarioEnMemoria(RolUsuario::Cliente));

        $pago->setRelations([
            'verificador' => null,
            'historial' => new Collection([$fila]),
            'pedido' => $this->pedido($datosPedido)->setRelation('detalles', new Collection),
        ]);

        $this->pagos->shouldReceive('buscarParaCaja')->once()->with(9, \Mockery::type(Usuario::class))->andReturn($pago);
        $this->pagos->shouldReceive('tieneReferenciaRepetida')->once()->andReturn($repetida);
    }
}
