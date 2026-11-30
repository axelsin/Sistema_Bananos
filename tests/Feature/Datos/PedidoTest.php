<?php

namespace Tests\Feature\Datos;

use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Models\Adicion;
use App\Models\Pedido;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class PedidoTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_un_pedido_nuevo_empieza_pendiente_de_pago_y_en_una_sede_activa(): void
    {
        $this->assertSame(EstadoPedido::PendientePago, $this->crearPedido()->estado);

        $inactiva = $this->crearSede(['activa' => false]);
        $this->assertBaseRechaza('sede activa', fn () => $this->crearPedido(sede: $inactiva));

        $this->assertBaseRechaza('pendiente de pago', function () {
            $pedido = new Pedido(['tipo_entrega' => TipoEntrega::Recojo]);
            $pedido->id_usuario = $this->crearUsuario()->id_usuario;
            $pedido->id_sede = $this->crearSede()->id_sede;
            $pedido->estado = EstadoPedido::Recibido;
            $pedido->save();
        });
    }

    public function test_la_sede_de_un_pedido_no_cambia(): void
    {
        $pedido = $this->crearPedido();

        $this->assertBaseRechaza('No se puede cambiar la sede', function () use ($pedido) {
            $pedido->id_sede = $this->crearSede()->id_sede;
            $pedido->save();
        });
    }

    public function test_solo_un_pago_verificado_permite_pasar_a_recibido(): void
    {
        $intentar = fn (Pedido $pedido) => fn () => $this->cambiarEstado($pedido->fresh(), EstadoPedido::Recibido);

        $pedido = $this->crearPedidoConLinea();
        $this->assertBaseRechaza('aún no está verificado', $intentar($pedido));

        $pago = $this->crearPago($pedido, datos: [
            'metodo' => MetodoPago::Efectivo, 'billetera' => null, 'referencia' => null,
        ]);
        foreach ([EstadoPago::Pendiente, EstadoPago::Rechazado] as $estado) {
            $pago->estado = $estado;
            $pago->save();
            $this->assertBaseRechaza('aún no está verificado', $intentar($pedido));
        }

        $pago->estado = EstadoPago::Verificado;
        $pago->save();
        $recibido = $this->cambiarEstado($pedido, EstadoPedido::Recibido);

        $this->assertSame(EstadoPedido::Recibido, $recibido->estado);
        $this->assertNotNull($recibido->fecha_recibido);
    }

    public function test_los_cambios_posteriores_dependen_del_tipo_de_entrega(): void
    {
        foreach ([TipoEntrega::Recojo, TipoEntrega::Domicilio] as $tipo) {
            $pedido = $this->pedidoPagado($tipo);
            $this->cambiarEstado($pedido, EstadoPedido::Recibido, EstadoPedido::Preparacion, EstadoPedido::Listo);

            $domicilio = $tipo === TipoEntrega::Domicilio;
            $permitido = $domicilio ? EstadoPedido::EnCamino : EstadoPedido::Entregado;
            $prohibido = $domicilio ? EstadoPedido::Entregado : EstadoPedido::EnCamino;

            $this->assertBaseRechaza('no permitida', fn () => $this->cambiarEstado($pedido->fresh(), $prohibido));
            $this->assertSame($permitido, $this->cambiarEstado($pedido, $permitido)->estado);
        }
    }

    public function test_un_pedido_pagado_no_se_cancela_sin_reembolso(): void
    {
        $pedido = $this->pedidoPagado();
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);

        $this->assertBaseRechaza('reembolso', fn () => $this->cambiarEstado($pedido->fresh(), EstadoPedido::Cancelado));

        $pago = $pedido->pago()->first();
        $pago->estado = EstadoPago::Reembolsado;
        $pago->save();

        $this->assertNotNull($pago->refresh()->fecha_reembolso);
        $this->assertSame(EstadoPedido::Cancelado, $this->cambiarEstado($pedido, EstadoPedido::Cancelado)->estado);
    }

    public function test_cada_cambio_registra_al_usuario_y_una_sola_notificacion(): void
    {
        $cajero = $this->crearUsuario(RolUsuario::Caja, $this->crearSede());
        $pedido = $this->pedidoPagado();

        DB::select("select set_config('bananos.id_usuario', ?, true)", [(string) $cajero->id_usuario]);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);
        DB::select("select set_config('bananos.id_usuario', '', true)");
        $this->cambiarEstado($pedido, EstadoPedido::Preparacion);

        $historial = $pedido->historial()->orderBy('id_historial')->get();
        $this->assertSame(
            [$pedido->id_usuario, $cajero->id_usuario, null],
            $historial->pluck('id_usuario')->all(),
        );

        $avisos = $pedido->notificaciones()->orderBy('id_notificacion')->get();
        $this->assertCount(2, $avisos);
        $this->assertSame(EstadoPedido::Recibido, $avisos[0]->estado);
        $this->assertSame("Tu pedido #{$pedido->id_pedido} está en preparación", $avisos[1]->mensaje);
    }

    public function test_cambiar_el_rol_del_cocinero_no_bloquea_sus_pedidos(): void
    {
        $cocinero = $this->crearUsuario(RolUsuario::Cocina, $this->crearSede());
        $pedido = $this->pedidoPagado();
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);
        $pedido->id_cocinero = $cocinero->id_usuario;
        $this->cambiarEstado($pedido, EstadoPedido::Preparacion);

        $cocinero->rol = RolUsuario::Caja;
        $cocinero->save();
        $this->assertSame(EstadoPedido::Listo, $this->cambiarEstado($pedido, EstadoPedido::Listo)->estado);

        $otro = $this->pedidoPagado();
        $this->assertBaseRechaza('no tiene rol de cocina', function () use ($otro, $cocinero) {
            $otro->id_cocinero = $cocinero->id_usuario;
            $otro->save();
        });
    }

    public function test_el_total_incluye_adiciones_y_envio_antes_del_commit(): void
    {
        $pedido = $this->crearPedido(TipoEntrega::Domicilio, envio: '4.00');
        $producto = $this->crearProducto('8.00');
        $miel = Adicion::create(['nombre' => 'Miel de prueba', 'precio' => '1.50']);

        $linea = $this->agregarLinea($pedido, $producto, 2);
        $otra = $this->agregarLinea($pedido, $producto);
        $linea->adiciones()->attach($miel->id_adicion);

        $this->assertSame('4.00', $pedido->refresh()->total);
        $this->forzarTotales();

        $this->assertSame('1.50', $linea->refresh()->precio_adiciones);
        $this->assertSame('19.00', $linea->subtotal);
        $this->assertSame('8.00', $otra->refresh()->subtotal);
        $this->assertSame('31.00', $pedido->refresh()->total);
        $this->assertSame(EstadoPago::Pendiente, $this->crearPago($pedido)->estado);
    }

    public function test_conserva_nombres_y_precios_aunque_cambie_la_carta(): void
    {
        $pedido = $this->crearPedido();
        $producto = $this->crearProducto('8.00');
        $miel = Adicion::create(['nombre' => 'Miel de prueba', 'precio' => '1.50']);
        $linea = $this->agregarLinea($pedido, $producto);
        $linea->adiciones()->attach($miel->id_adicion);
        $nombre = $producto->nombre;

        Producto::whereKey($producto->id_producto)->update(['nombre' => 'Otro', 'precio' => '20.00', 'disponible' => false]);
        Adicion::whereKey($miel->id_adicion)->update(['nombre' => 'Otra', 'precio' => '9.00']);

        $this->assertBaseRechaza('no está disponible', fn () => $this->agregarLinea($pedido, $producto));

        $linea->refresh();
        $linea->cantidad = 2;
        $linea->save();

        $this->assertSame($nombre, $linea->refresh()->nombre_producto);
        $this->assertSame('19.00', $linea->subtotal);
        $this->assertSame('Miel de prueba', $linea->adiciones()->first()->pivot->nombre);

        $linea->adiciones()->detach($miel->id_adicion);
        $this->assertSame('16.00', $linea->refresh()->subtotal);
    }

    public function test_la_cocina_solo_ve_pedidos_pagados_por_orden_de_confirmacion(): void
    {
        $primeroEnCrearse = $this->pedidoPagado();
        $primeroEnPagarse = $this->pedidoPagado();
        $sinPago = $this->crearPedidoConLinea();

        $this->cambiarEstado($primeroEnPagarse, EstadoPedido::Recibido);
        $this->cambiarEstado($primeroEnCrearse, EstadoPedido::Recibido);

        $cola = DB::table('v_panel_cocina')->orderBy('fecha_cola')->orderBy('id_pedido')->get();

        $this->assertSame(
            [$primeroEnPagarse->id_pedido, $primeroEnCrearse->id_pedido],
            $cola->pluck('id_pedido')->all(),
        );
        $this->assertNotContains($sinPago->id_pedido, $cola->pluck('id_pedido'));
        $this->assertSame($primeroEnPagarse->id_sede, $cola[0]->id_sede);
    }

    private function pedidoPagado(TipoEntrega $tipo = TipoEntrega::Recojo): Pedido
    {
        $pedido = $this->crearPedidoConLinea($tipo);
        $this->crearPago($pedido, EstadoPago::Verificado);

        return $pedido;
    }
}
