<?php

namespace App\Http\Controllers\Cliente;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\DTO\PasoPedido;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operaciones\CancelarMiPedidoRequest;
use App\Policies\PedidoPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** C09 y C11: pedidos del cliente. Los de otra persona responden 404. */
class PedidoController extends Controller
{
    public function __construct(private readonly PedidoDAO $pedidos) {}

    public function show(Request $request, int $idPedido): View
    {
        $pedido = $this->pedidos->buscarDeUsuario($idPedido, $request->user()->id_usuario);
        abort_if($pedido === null, 404);

        return view('cliente.pedidos.show', [
            'pedido' => $pedido,
            'pasos' => PasoPedido::lineaDeTiempo($pedido),
            'pagoEnRevision' => PedidoPolicy::pagoEnRevision($pedido->pago),
        ]);
    }

    /** La página de seguimiento lo consulta hasta que el pedido termina. */
    public function estado(Request $request, int $idPedido): JsonResponse
    {
        $pedido = $this->pedidos->buscarEstadoDeUsuario($idPedido, $request->user()->id_usuario);
        abort_if($pedido === null, 404);

        return response()->json([
            'estado' => $pedido->estado->value,
            'etiqueta' => $pedido->estado->etiqueta(),
            'estado_pago' => $pedido->pago?->estado->value,
            'final' => $pedido->estado->esFinal(),
        ]);
    }

    public function cancelar(CancelarMiPedidoRequest $request, int $idPedido): RedirectResponse
    {
        $this->pedidos->cancelarPendiente($idPedido, $request->validated('motivo'), $request->user());

        return to_route('cliente.pedidos.show', ['idPedido' => $idPedido])
            ->with('success', "Cancelaste el pedido #{$idPedido}.");
    }
}
