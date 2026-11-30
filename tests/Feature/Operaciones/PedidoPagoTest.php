<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\NotificacionDAO;
use App\DAO\Contracts\PedidoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Exceptions\ReglaNegocioException;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

/** Métodos que usa PagoDAO dentro de su propia transacción. */
#[Group('postgres')]
class PedidoPagoTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_solo_un_pedido_pendiente_y_con_pago_verificado_pasa_a_recibido(): void
    {
        $cajero = $this->crearUsuario(RolUsuario::Caja, $this->crearSede());
        $pedido = $this->crearPedidoConLinea();
        $marcar = fn (): Pedido => $this->dao()->marcarRecibido($pedido->id_pedido, $cajero->id_usuario);

        $this->assertRegla('no está verificado', $marcar);

        $this->crearPago($pedido, EstadoPago::Verificado);
        $recibido = $marcar();

        $this->assertSame(EstadoPedido::Recibido, $recibido->estado);
        $this->assertNotNull($recibido->fecha_recibido);
        $this->assertSame($cajero->id_usuario, $recibido->historial()->orderByDesc('id_historial')->value('id_usuario'));
        $this->assertSame(1, $recibido->notificaciones()->count());
        $this->assertSame(0, MovimientoInventario::count());

        $this->assertRegla('ya no está pendiente de pago', $marcar);
    }

    public function test_un_pedido_solo_se_cancela_despues_del_reembolso(): void
    {
        $admin = $this->crearUsuario(RolUsuario::Administrador);
        $pedido = $this->crearPedidoConLinea();
        $pago = $this->crearPago($pedido, EstadoPago::Verificado);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);
        $cancelar = fn (): Pedido => $this->dao()
            ->cancelarReembolsado($pedido->id_pedido, $admin->id_usuario, '  Sin   insumos  ');

        $this->assertRegla('Registra el reembolso', $cancelar);

        $pago->estado = EstadoPago::Reembolsado;
        $pago->save();
        $cancelado = $cancelar();

        $this->assertSame(EstadoPedido::Cancelado, $cancelado->estado);
        $this->assertSame('Sin insumos', $cancelado->motivo_cancelacion);
        $this->assertSame(0, MovimientoInventario::count());

        $this->assertRegla('no se puede cancelar', $cancelar);
    }

    public function test_no_se_cancela_un_pedido_que_ya_esta_en_preparacion(): void
    {
        $admin = $this->crearUsuario(RolUsuario::Administrador);
        $pedido = $this->crearPedidoConLinea();
        $pago = $this->crearPago($pedido, EstadoPago::Verificado);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido, EstadoPedido::Preparacion);
        $pago->estado = EstadoPago::Reembolsado;
        $pago->save();

        $this->assertRegla('no se puede cancelar', fn () => $this->dao()
            ->cancelarReembolsado($pedido->id_pedido, $admin->id_usuario, 'Motivo'));
    }

    public function test_crea_un_aviso_sin_estado_y_sin_pasarse_del_limite(): void
    {
        $cliente = $this->crearUsuario();

        app(NotificacionDAO::class)->crear($cliente->id_usuario, null, str_repeat('ñ', 300));

        $aviso = $cliente->notificaciones()->sole();
        $this->assertNull($aviso->estado);
        $this->assertFalse($aviso->leida);
        $this->assertSame(250, mb_strlen($aviso->mensaje));
    }

    private function dao(): PedidoDAO
    {
        return app(PedidoDAO::class);
    }

    /** Usa un savepoint para que la prueba pueda continuar después del error. */
    private function assertRegla(string $texto, Closure $operacion): void
    {
        try {
            DB::transaction($operacion);
        } catch (ReglaNegocioException $error) {
            $this->assertStringContainsString($texto, $error->getMessage());

            return;
        }

        $this->fail("La operación debió rechazarse: {$texto}");
    }
}
