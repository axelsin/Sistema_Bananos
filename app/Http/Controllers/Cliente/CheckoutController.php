<?php

namespace App\Http\Controllers\Cliente;

use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\DireccionDAO;
use App\Enums\EstadoPedido;
use App\Exceptions\ReglaNegocioException;
use App\Http\Controllers\Cliente\Concerns\ExigeSede;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\ConfirmarPedidoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** RF-04: entrega y confirmación del pedido (C06). */
class CheckoutController extends Controller
{
    use ExigeSede;

    public function __construct(
        private readonly CarritoDAO $carritos,
        private readonly DireccionDAO $direcciones,
    ) {}

    public function create(Request $request): View|RedirectResponse
    {
        $idUsuario = $request->user()->id_usuario;
        $carrito = $this->carritos->buscarActivo($idUsuario);
        if (! $this->tieneSede($carrito)) {
            return $this->pedirSede($carrito);
        }

        $resumen = $this->carritos->resumir($carrito);
        if (! $resumen->puedeConfirmarse()) {
            // Si la confirmación acaba de fallar, conserva su aviso.
            return to_route('cliente.carrito.index')->with('error', session('error') ?? ($resumen->lineas === []
                ? 'Tu carrito está vacío.'
                : 'Corrige los productos marcados antes de continuar.'));
        }

        return view('cliente.checkout.create', [
            'carrito' => $carrito,
            'sede' => $carrito->sede,
            'resumen' => $resumen,
            'direcciones' => $this->direcciones->listarPorUsuario($idUsuario),
        ]);
    }

    /** No exige un carrito activo ni una sede, para que se pueda repetir. */
    public function store(ConfirmarPedidoRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        try {
            $pedido = $this->carritos->confirmar($request->user()->id_usuario, (int) $datos['id_carrito'], $datos);
        } catch (ReglaNegocioException $error) {
            $request->flash(); // Conserva la dirección y las observaciones al volver.

            throw $error;
        }

        return to_route(
            $pedido->estado === EstadoPedido::PendientePago ? 'pagos.mostrar' : 'cliente.pedidos.show',
            ['idPedido' => $pedido->id_pedido],
        );
    }
}
