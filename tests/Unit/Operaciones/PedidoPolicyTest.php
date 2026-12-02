<?php

namespace Tests\Unit\Operaciones;

use App\Enums\EstadoPago;
use App\Enums\EstadoPedido as Estado;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario as Rol;
use App\Enums\TipoEntrega;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Policies\PedidoPolicy;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. Los usuarios del personal trabajan en la sede 3. */
class PedidoPolicyTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private const PERMITIDO = 200;

    /** @return array<string, array{Estado, TipoEntrega, list<Rol>}> */
    public static function cambios(): array
    {
        return [
            'preparación' => [Estado::Preparacion, TipoEntrega::Recojo, [Rol::Cocina, Rol::Administrador]],
            'listo' => [Estado::Listo, TipoEntrega::Domicilio, [Rol::Cocina, Rol::Administrador]],
            'en camino' => [Estado::EnCamino, TipoEntrega::Domicilio, [Rol::Repartidor, Rol::Administrador]],
            'entregado en recojo' => [Estado::Entregado, TipoEntrega::Recojo, [Rol::Caja, Rol::Administrador]],
            'entregado en el local' => [Estado::Entregado, TipoEntrega::Local, [Rol::Caja, Rol::Administrador]],
            'entregado a domicilio' => [Estado::Entregado, TipoEntrega::Domicilio, [Rol::Repartidor, Rol::Administrador]],
            'recibido' => [Estado::Recibido, TipoEntrega::Recojo, []],
            'cancelado' => [Estado::Cancelado, TipoEntrega::Recojo, []],
        ];
    }

    /** @param list<Rol> $permitidos */
    #[DataProvider('cambios')]
    public function test_cada_cambio_lo_hace_solo_el_rol_indicado(Estado $nuevo, TipoEntrega $tipo, array $permitidos): void
    {
        $pedido = $this->pedido($tipo, ['id_repartidor' => 1]);

        foreach (Rol::cases() as $rol) {
            $this->assertSame(
                in_array($rol, $permitidos, true) ? self::PERMITIDO : 403,
                $this->respuesta($this->usuarioEnMemoria($rol), 'cambiarEstado', [$pedido, $nuevo]),
                $rol->value,
            );
        }
    }

    public function test_el_personal_de_otra_sede_o_sin_sede_recibe_404(): void
    {
        foreach ([4, null] as $idSede) {
            foreach ([Rol::Caja, Rol::Cocina, Rol::Repartidor] as $rol) {
                $usuario = $this->usuarioEnMemoria($rol, ['id_sede' => $idSede]);

                foreach ([$this->pedido(), $this->pedido(datos: ['id_sede' => null])] as $pedido) {
                    $this->assertSame(404, $this->respuesta($usuario, 'cambiarEstado', [$pedido, Estado::Listo]));
                    $this->assertSame(404, $this->respuesta($usuario, 'gestionar', $pedido));
                    $this->assertSame(404, $this->respuesta($usuario, 'cancelar', $pedido));
                }
            }
        }
    }

    public function test_solo_entrega_el_repartidor_que_tomo_el_pedido(): void
    {
        $pedido = $this->pedido(TipoEntrega::Domicilio, ['id_repartidor' => 8]);

        $asignado = $this->usuarioEnMemoria(Rol::Repartidor, ['id_usuario' => 8]);
        $this->assertSame(self::PERMITIDO, $this->respuesta($asignado, 'cambiarEstado', [$pedido, Estado::Entregado]));

        $otro = $this->usuarioEnMemoria(Rol::Repartidor, ['id_usuario' => 9]);
        $this->assertSame(403, $this->respuesta($otro, 'cambiarEstado', [$pedido, Estado::Entregado]));
    }

    public function test_cancelan_el_dueno_caja_de_la_sede_y_el_administrador(): void
    {
        $pedido = $this->pedido(datos: ['id_usuario' => 20]);

        foreach ([
            [$this->usuarioEnMemoria(Rol::Cliente, ['id_usuario' => 20]), self::PERMITIDO],
            [$this->usuarioEnMemoria(Rol::Cliente, ['id_usuario' => 21]), 404],
            [$this->usuarioEnMemoria(Rol::Caja), self::PERMITIDO],
            [$this->usuarioEnMemoria(Rol::Administrador), self::PERMITIDO],
            [$this->usuarioEnMemoria(Rol::Cocina), 403],
            [$this->usuarioEnMemoria(Rol::Repartidor), 403],
        ] as [$usuario, $esperado]) {
            $this->assertSame($esperado, $this->respuesta($usuario, 'cancelar', $pedido));
        }
    }

    public function test_solo_un_pago_electronico_pendiente_esta_en_revision(): void
    {
        $pago = fn (MetodoPago $metodo, EstadoPago $estado, ?string $referencia = null) => (new Pago)
            ->forceFill(['metodo' => $metodo, 'estado' => $estado, 'referencia' => $referencia]);

        $this->assertFalse(PedidoPolicy::pagoEnRevision(null));
        $this->assertTrue(PedidoPolicy::pagoEnRevision($pago(MetodoPago::BilleteraDigital, EstadoPago::Pendiente)));
        $this->assertTrue(PedidoPolicy::pagoEnRevision($pago(MetodoPago::Transferencia, EstadoPago::Pendiente)));
        $this->assertTrue(PedidoPolicy::pagoEnRevision($pago(MetodoPago::Tarjeta, EstadoPago::Pendiente, '123')));
        $this->assertFalse(PedidoPolicy::pagoEnRevision($pago(MetodoPago::Tarjeta, EstadoPago::Pendiente)));
        $this->assertFalse(PedidoPolicy::pagoEnRevision($pago(MetodoPago::Efectivo, EstadoPago::Pendiente)));
        $this->assertFalse(PedidoPolicy::pagoEnRevision($pago(MetodoPago::BilleteraDigital, EstadoPago::Rechazado)));
    }

    private function respuesta(Usuario $usuario, string $permiso, mixed $datos): int
    {
        $respuesta = Gate::forUser($usuario)->inspect($permiso, $datos);

        return $respuesta->allowed() ? self::PERMITIDO : ($respuesta->status() ?? 403);
    }

    /** @param array<string, mixed> $datos */
    private function pedido(TipoEntrega $tipo = TipoEntrega::Recojo, array $datos = []): Pedido
    {
        return (new Pedido)->forceFill($datos + [
            'id_pedido' => 10,
            'id_usuario' => 20,
            'id_sede' => 3,
            'id_repartidor' => null,
            'tipo_entrega' => $tipo,
        ]);
    }
}
