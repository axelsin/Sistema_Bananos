<?php

namespace App\Policies;

use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

/**
 * Quién puede ver o cambiar un pedido. No revisa su estado actual: eso lo hace PedidoDAO
 * después de bloquear la fila.
 *
 * Un pedido de otro cliente o de otra sede responde 404; un rol sin permiso, 403.
 */
class PedidoPolicy
{
    /** Ver el pedido en la pantalla de gestión. */
    public function gestionar(Usuario $usuario, Pedido $pedido): Response
    {
        return $this->permitirPersonal($usuario, $pedido, $usuario->rol === RolUsuario::Caja);
    }

    public function cambiarEstado(Usuario $usuario, Pedido $pedido, EstadoPedido $nuevo): Response
    {
        $domicilio = $pedido->tipo_entrega === TipoEntrega::Domicilio;

        return match ($nuevo) {
            EstadoPedido::Preparacion, EstadoPedido::Listo => $this
                ->permitirPersonal($usuario, $pedido, $usuario->rol === RolUsuario::Cocina),
            EstadoPedido::EnCamino => $this
                ->permitirPersonal($usuario, $pedido, $usuario->rol === RolUsuario::Repartidor),
            EstadoPedido::Entregado => $this->permitirPersonal($usuario, $pedido, $domicilio
                ? $usuario->rol === RolUsuario::Repartidor && $pedido->id_repartidor === $usuario->id_usuario
                : $usuario->rol === RolUsuario::Caja),
            // Recibir y cancelar tienen sus propias operaciones, ligadas al pago.
            default => Response::deny(),
        };
    }

    /** Cancelar antes de pagar. Los pedidos pagados se cancelan desde el reembolso. */
    public function cancelar(Usuario $usuario, Pedido $pedido): Response
    {
        if ($usuario->rol === RolUsuario::Cliente) {
            return $pedido->id_usuario === $usuario->id_usuario ? Response::allow() : Response::denyAsNotFound();
        }

        return $this->permitirPersonal($usuario, $pedido, $usuario->rol === RolUsuario::Caja);
    }

    /**
     * El cliente ya pudo haber enviado el dinero. Una tarjeta sin número de operación
     * todavía no se cobró en el local.
     */
    public static function pagoEnRevision(?Pago $pago): bool
    {
        return $pago?->estado === EstadoPago::Pendiente && match ($pago->metodo) {
            MetodoPago::BilleteraDigital, MetodoPago::Transferencia => true,
            MetodoPago::Tarjeta => $pago->referencia !== null,
            MetodoPago::Efectivo => false,
        };
    }

    /** El administrador ve todas las sedes. El resto del personal, solo la suya. */
    private function permitirPersonal(Usuario $usuario, Pedido $pedido, bool $rolPermitido): Response
    {
        if ($usuario->rol === RolUsuario::Administrador) {
            return Response::allow();
        }
        if ($usuario->rol->requiereSede() && ($usuario->id_sede === null || $usuario->id_sede !== $pedido->id_sede)) {
            return Response::denyAsNotFound();
        }

        return $rolPermitido ? Response::allow() : Response::deny();
    }
}
