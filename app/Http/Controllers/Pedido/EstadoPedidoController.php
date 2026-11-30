<?php

namespace App\Http\Controllers\Pedido;

use App\DAO\Contracts\PedidoDAO;
use App\Enums\EstadoPedido;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operaciones\CambiarEstadoRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** RF-06: cambios de estado que hace el personal. */
class EstadoPedidoController extends Controller
{
    public function __construct(private readonly PedidoDAO $pedidos) {}

    public function update(CambiarEstadoRequest $request, int $idPedido): RedirectResponse|JsonResponse
    {
        $pedido = $this->pedidos->cambiarEstado(
            $idPedido,
            EstadoPedido::from($request->validated('estado_actual')),
            EstadoPedido::from($request->validated('estado_nuevo')),
            $request->user(),
        );
        $mensaje = "Pedido #{$idPedido}: {$pedido->estado->etiqueta()}.";

        return $request->expectsJson()
            ? response()->json(['message' => $mensaje, 'estado' => $pedido->estado->value])
            : back()->with('success', $mensaje);
    }
}
