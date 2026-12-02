<?php

namespace App\Http\Controllers;

use App\DAO\Contracts\PagoDAO;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Http\Requests\Facturacion\RegistrarPagoRequest;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** C07 y C07b: el cliente paga su pedido y ve si el pago fue aceptado. */
class PagoController extends Controller
{
    public function __construct(private readonly PagoDAO $pagos) {}

    public function mostrar(#[CurrentUser] Usuario $usuario, int $idPedido): View|RedirectResponse
    {
        $pedido = $this->buscar($idPedido, $usuario);

        if ($pedido->comprobante !== null) {
            session()->reflash();

            return to_route('comprobantes.mostrar', $idPedido);
        }

        $puedePagar = $pedido->estado === EstadoPedido::PendientePago
            && ($pedido->pago === null || $pedido->pago->sePuedeCambiar());
        $faltantes = $puedePagar ? $this->pagos->consultarFaltantes($pedido) : [];

        return view('pagos.mostrar', [
            'pedido' => $pedido,
            'pago' => $pedido->pago,
            'puedePagar' => $puedePagar,
            'medios' => MedioPago::paraEntrega($pedido->tipo_entrega),
            'faltantes' => $faltantes === [] ? null : Pago::describirFaltantes($faltantes),
            'version' => $this->version($pedido),
        ]);
    }

    public function registrar(RegistrarPagoRequest $solicitud, #[CurrentUser] Usuario $usuario, int $idPedido): RedirectResponse
    {
        $pago = $this->pagos->registrar($idPedido, $usuario->id_usuario, $solicitud->validated());

        return to_route('pagos.mostrar', $idPedido)->with('success', $pago->medio()?->esBilletera()
            ? 'Registramos tu pago. Caja lo revisará.'
            : 'Registramos tu elección. Paga en la caja de la sede.');
    }

    /** Si "version" cambia, la página se recarga. No incluye datos del pago. */
    public function estado(#[CurrentUser] Usuario $usuario, int $idPedido): JsonResponse
    {
        $pedido = $this->buscar($idPedido, $usuario);

        return response()->json([
            'etiqueta' => Pago::etiquetaEstado($pedido->pago, $pedido),
            'version' => $this->version($pedido),
        ]);
    }

    private function buscar(int $idPedido, Usuario $usuario): Pedido
    {
        return $this->pagos->buscarPedidoDeCliente($idPedido, $usuario->id_usuario) ?? abort(404);
    }

    private function version(Pedido $pedido): string
    {
        return implode('-', [
            $pedido->estado->value,
            $pedido->pago?->estado->value ?? 'sin_pago',
            $pedido->pago?->intento ?? 0,
        ]);
    }
}
