<?php

namespace Tests\Feature\Facturacion;

use App\DAO\Contracts\PagoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\RolUsuario;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Testing\TestResponse;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class ReembolsoTest extends TestCase
{
    use CreaPagosEnMemoria;
    use CreaUsuariosEnMemoria;

    private const RUTA = '/admin/pagos/9/reembolsar';

    private MockInterface $pagos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pagos = $this->mock(PagoDAO::class);
    }

    public function test_solo_el_administrador_registra_devoluciones(): void
    {
        $this->post(self::RUTA)->assertRedirect(route('login'));

        foreach (RolUsuario::cases() as $rol) {
            if ($rol !== RolUsuario::Administrador) {
                $this->actingAs($this->usuarioEnMemoria($rol))->post(self::RUTA)->assertForbidden();
            }
        }
    }

    public function test_envia_solo_los_datos_validados(): void
    {
        $this->pagos->shouldReceive('reembolsar')->once()
            ->with(9, 2, ['motivo' => 'No hay stock', 'referencia' => 'DEV-0001', 'abono_recibido' => true], Mockery::type(Usuario::class))
            ->andReturn($this->pagoEnMemoria(MedioPago::Yape, EstadoPago::Reembolsado));

        $this->enviar([
            'intento' => '2', 'motivo' => ' No hay  stock ', 'referencia' => 'dev-0001',
            'abono_recibido' => '1', 'confirmacion' => '1', 'monto' => '1.00',
        ])->assertRedirect(route('caja.pagos.mostrar', 9))->assertSessionHas('success');
    }

    /** @param array<string, mixed> $datos */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos_y_no_los_guarda_en_la_sesion(array $datos, string $campo): void
    {
        $this->enviar($datos + ['intento' => 1, 'motivo' => 'No hay stock', 'referencia' => 'DEV-0001', 'confirmacion' => '1'])
            ->assertSessionHasErrors($campo);

        $this->assertSame([], session('_old_input'));
        $this->assertStringNotContainsString('4111', json_encode(session()->all()));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function datosInvalidos(): array
    {
        return [
            'sin confirmar' => [['confirmacion' => '0'], 'confirmacion'],
            'sin motivo' => [['motivo' => ''], 'motivo'],
            'sin intento' => [['intento' => ''], 'intento'],
            'tarjeta en el motivo' => [['motivo' => 'Tarjeta 4111 1111 1111 1111'], 'motivo'],
            'tarjeta en la referencia' => [['referencia' => '4111-1111-1111-1111'], 'referencia'],
        ];
    }

    public function test_un_pago_en_revision_pide_confirmar_que_llego_el_dinero(): void
    {
        $this->verComo(RolUsuario::Administrador, MedioPago::Yape, EstadoPago::Pendiente, EstadoPedido::PendientePago)
            ->assertSee(route('admin.pagos.reembolsar', 9))
            ->assertSee('name="abono_recibido"', false)
            ->assertSee('name="referencia"', false)
            ->assertSee('name="confirmacion"', false);
    }

    public function test_el_efectivo_no_pide_referencia(): void
    {
        $this->verComo(RolUsuario::Administrador, MedioPago::Efectivo, EstadoPago::Verificado, EstadoPedido::Recibido)
            ->assertSee(route('admin.pagos.reembolsar', 9))
            ->assertSee('el comprobante quedará anulado')
            ->assertDontSee('name="referencia"', false)
            ->assertDontSee('name="abono_recibido"', false);
    }

    #[DataProvider('sinDevolucion')]
    public function test_no_muestra_la_devolucion_si_no_se_permite(RolUsuario $rol, MedioPago $medio, EstadoPago $estado, EstadoPedido $estadoPedido): void
    {
        $this->verComo($rol, $medio, $estado, $estadoPedido)->assertDontSee(route('admin.pagos.reembolsar', 9));
    }

    /** @return array<string, array{RolUsuario, MedioPago, EstadoPago, EstadoPedido}> */
    public static function sinDevolucion(): array
    {
        $admin = RolUsuario::Administrador;

        return [
            'caja' => [RolUsuario::Caja, MedioPago::Yape, EstadoPago::Verificado, EstadoPedido::Recibido],
            'efectivo pendiente' => [$admin, MedioPago::Efectivo, EstadoPago::Pendiente, EstadoPedido::PendientePago],
            'pedido cancelado' => [$admin, MedioPago::Tarjeta, EstadoPago::Pendiente, EstadoPedido::Cancelado],
            'en preparación' => [$admin, MedioPago::Yape, EstadoPago::Verificado, EstadoPedido::Preparacion],
            'ya reembolsado' => [$admin, MedioPago::Yape, EstadoPago::Reembolsado, EstadoPedido::Cancelado],
        ];
    }

    /** @param array<string, mixed> $datos */
    private function enviar(array $datos): TestResponse
    {
        return $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador))
            ->from('/caja/pagos/9')->post(self::RUTA, $datos);
    }

    private function verComo(RolUsuario $rol, MedioPago $medio, EstadoPago $estado, EstadoPedido $estadoPedido): TestResponse
    {
        $pago = $this->pagoEnMemoria($medio, $estado);
        $pago->setRelation('historial', new Collection);
        $pago->setRelation('pedido', $this->pedidoEnMemoria(['estado' => $estadoPedido])->setRelation('detalles', new Collection)
            ->setRelation('usuario', $this->usuarioEnMemoria(RolUsuario::Cliente)));
        $this->pagos->shouldReceive('buscarParaCaja')->once()->andReturn($pago);
        $this->pagos->shouldReceive('tieneReferenciaRepetida')->once()->andReturn(false);

        return $this->actingAs($this->usuarioEnMemoria($rol))->get('/caja/pagos/9')->assertOk();
    }
}
