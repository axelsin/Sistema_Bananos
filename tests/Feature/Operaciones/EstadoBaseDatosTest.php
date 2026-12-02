<?php

namespace Tests\Feature\Operaciones;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\DTO\RangoFechas;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido as Estado;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Models\Pedido;
use App\Models\Sede;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

/** Cambios de estado, reparto y cancelaciones. */
#[Group('postgres')]
class EstadoBaseDatosTest extends DatabaseTestCase
{
    use CreaDatos;

    private Sede $sede;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sede = $this->crearSede();
    }

    public function test_cada_cambio_guarda_un_historial_y_una_notificacion(): void
    {
        $cocinero = $this->crearUsuario(RolUsuario::Cocina, $this->sede);
        $pedido = $this->pedido(Estado::Recibido);
        [$historial, $avisos] = [$pedido->historial()->count(), $pedido->notificaciones()->count()];

        $this->cambiar($cocinero, $pedido, Estado::Recibido, Estado::Preparacion)->assertOk();

        $pedido->refresh();
        $this->assertSame(Estado::Preparacion, $pedido->estado);
        $this->assertSame($cocinero->id_usuario, $pedido->id_cocinero);
        $this->assertSame($historial + 1, $pedido->historial()->count());
        $this->assertSame($avisos + 1, $pedido->notificaciones()->count());
        $this->assertSame(
            $cocinero->id_usuario,
            $pedido->historial()->orderByDesc('id_historial')->value('id_usuario'),
        );
    }

    public function test_un_estado_desactualizado_no_cambia_el_pedido(): void
    {
        $cocinero = $this->crearUsuario(RolUsuario::Cocina, $this->sede);
        $pedido = $this->pedido(Estado::Recibido, Estado::Preparacion);
        $historial = $pedido->historial()->count();

        $this->cambiar($cocinero, $pedido, Estado::Recibido, Estado::Preparacion)
            ->assertConflict()
            ->assertJson(['message' => 'El pedido ya fue actualizado']);
        $this->assertSame($historial, $pedido->historial()->count());
    }

    public function test_los_permisos_se_revisan_antes_que_el_estado(): void
    {
        $pedido = $this->pedido(Estado::Recibido);
        $deOtraSede = $this->crearUsuario(RolUsuario::Cocina, $this->crearSede());
        $caja = $this->crearUsuario(RolUsuario::Caja, $this->sede);

        // El estado enviado también es incorrecto, pero no se revela.
        $this->cambiar($deOtraSede, $pedido, Estado::Listo, Estado::Preparacion)->assertNotFound();
        $this->cambiar($caja, $pedido, Estado::Listo, Estado::Preparacion)->assertForbidden();
        $this->assertSame(Estado::Recibido, $pedido->refresh()->estado);
    }

    public function test_el_primer_repartidor_se_queda_con_el_pedido(): void
    {
        $primero = $this->crearUsuario(RolUsuario::Repartidor, $this->sede);
        $segundo = $this->crearUsuario(RolUsuario::Repartidor, $this->sede);
        $pedido = $this->pedidoListo(TipoEntrega::Domicilio);
        $historial = $pedido->historial()->count();
        $dao = app(PedidoDAO::class);
        $this->assertCount(1, $dao->listarPorRepartir($this->sede->id_sede));

        // Un domicilio no pasa directamente a entregado, ni siquiera con el administrador.
        $admin = $this->crearUsuario(RolUsuario::Administrador);
        $this->cambiar($admin, $pedido, Estado::Listo, Estado::Entregado)->assertConflict();

        $this->cambiar($primero, $pedido, Estado::Listo, Estado::EnCamino)->assertOk();
        $this->cambiar($segundo, $pedido, Estado::Listo, Estado::EnCamino)->assertConflict();
        $this->assertSame($primero->id_usuario, $pedido->refresh()->id_repartidor);
        $this->assertSame($historial + 1, $pedido->historial()->count());

        $propios = fn (Usuario $usuario) => $dao
            ->listarDeRepartidor($usuario->id_usuario, $this->sede->id_sede, RangoFechas::hoy());
        $this->assertCount(0, $dao->listarPorRepartir($this->sede->id_sede));
        $this->assertCount(1, $propios($primero));
        $this->assertCount(0, $propios($segundo));

        $this->cambiar($segundo, $pedido, Estado::EnCamino, Estado::Entregado)->assertForbidden();
        $this->cambiar($primero, $pedido, Estado::EnCamino, Estado::Entregado)->assertOk();
        $this->assertCount(1, $propios($primero));
        $this->travel(1)->days();
        $this->assertCount(0, $propios($primero));
    }

    public function test_caja_entrega_los_pedidos_de_recojo_y_de_local(): void
    {
        $caja = $this->crearUsuario(RolUsuario::Caja, $this->sede);

        foreach ([TipoEntrega::Recojo, TipoEntrega::Local] as $tipo) {
            $pedido = $this->pedidoListo($tipo);
            $this->cambiar($caja, $pedido, Estado::Listo, Estado::Entregado)->assertOk();
        }
    }

    public function test_el_cliente_cancela_solo_su_pedido_pendiente(): void
    {
        $pedido = $this->pedido();
        $dueno = $pedido->usuario()->first();
        $dao = app(PedidoDAO::class);
        $this->crearPago($pedido, datos: ['metodo' => MetodoPago::Efectivo, 'billetera' => null, 'referencia' => null]);

        $cancelado = $dao->cancelarPendiente($pedido->id_pedido, null, $dueno);
        $this->assertSame(Estado::Cancelado, $cancelado->estado);
        $this->assertNull($cancelado->motivo_cancelacion);

        $this->expectExceptionMessage('Solo se puede cancelar un pedido pendiente de pago.');
        $dao->cancelarPendiente($pedido->id_pedido, null, $dueno);
    }

    public function test_el_pago_puede_impedir_la_cancelacion(): void
    {
        $caja = $this->crearUsuario(RolUsuario::Caja, $this->sede);
        $cancelar = fn (Pedido $pedido, Usuario $usuario) => $this->actingAs($usuario)
            ->postJson(route('gestion.pedidos.cancelar', ['idPedido' => $pedido->id_pedido]), ['motivo' => 'Sin stock']);

        foreach ([EstadoPago::Pendiente, EstadoPago::Verificado] as $estado) {
            $pedido = $this->pedido();
            $this->crearPago($pedido, $estado);
            $cancelar($pedido, $caja)->assertConflict();
            $this->assertSame(Estado::PendientePago, $pedido->refresh()->estado);
        }

        $pedido = $this->pedido();
        $this->crearPago($pedido, EstadoPago::Rechazado);
        $cancelar($pedido, $this->crearUsuario(RolUsuario::Caja, $this->crearSede()))->assertNotFound();
        $cancelar($pedido, $caja)->assertRedirect();
        $this->assertSame('Sin stock', $pedido->refresh()->motivo_cancelacion);

        // Un pedido recibido solo se cancela con el reembolso.
        $cancelar($this->pedido(Estado::Recibido), $caja)->assertConflict();
    }

    private function cambiar(Usuario $usuario, Pedido $pedido, Estado $actual, Estado $nuevo): TestResponse
    {
        return $this->actingAs($usuario)->patchJson(
            route('pedidos.estado.update', ['idPedido' => $pedido->id_pedido]),
            ['estado_actual' => $actual->value, 'estado_nuevo' => $nuevo->value],
        );
    }

    private function pedidoListo(TipoEntrega $tipo): Pedido
    {
        return $this->avanzar($this->crearPedido($tipo, $this->sede), Estado::Recibido, Estado::Preparacion, Estado::Listo);
    }

    private function pedido(Estado ...$estados): Pedido
    {
        return $this->avanzar($this->crearPedido(sede: $this->sede), ...$estados);
    }

    private function avanzar(Pedido $pedido, Estado ...$estados): Pedido
    {
        $this->agregarLinea($pedido, $this->crearProducto());
        $this->forzarTotales();
        $pedido->refresh();
        if ($estados !== []) {
            $this->crearPago($pedido, EstadoPago::Verificado);
        }

        return $this->cambiarEstado($pedido, ...$estados);
    }
}
