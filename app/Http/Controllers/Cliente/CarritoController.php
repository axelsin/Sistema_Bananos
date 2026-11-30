<?php

namespace App\Http\Controllers\Cliente;

use App\DAO\Contracts\CarritoDAO;
use App\Exceptions\ReglaNegocioException;
use App\Http\Controllers\Cliente\Concerns\ExigeSede;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\ActualizarCantidadRequest;
use App\Http\Requests\Cliente\AgregarAlCarritoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** RF-03: carrito (C05). */
class CarritoController extends Controller
{
    use ExigeSede;

    public function __construct(private readonly CarritoDAO $carritos) {}

    public function index(Request $request): View|RedirectResponse
    {
        $carrito = $this->carritos->buscarActivo($request->user()->id_usuario);
        if (! $this->tieneSede($carrito)) {
            return $this->pedirSede($carrito);
        }

        return view('cliente.carrito.index', [
            'sede' => $carrito->sede,
            'resumen' => $this->carritos->resumir($carrito),
        ]);
    }

    public function store(AgregarAlCarritoRequest $request): RedirectResponse
    {
        try {
            $this->carritos->agregar($request->user()->id_usuario, $request->validated());
        } catch (ReglaNegocioException $error) {
            $request->flash(); // Conserva lo elegido al volver al producto.

            throw $error;
        }

        return to_route('cliente.carrito.index')->with('success', 'Producto agregado al carrito.');
    }

    public function update(ActualizarCantidadRequest $request, int $idDetalle): RedirectResponse
    {
        $this->carritos->actualizarCantidad(
            $request->user()->id_usuario, $idDetalle, (int) $request->validated('cantidad'),
        );

        return to_route('cliente.carrito.index')->with('success', 'Cantidad actualizada.');
    }

    public function destroy(Request $request, int $idDetalle): RedirectResponse
    {
        $this->carritos->quitar($request->user()->id_usuario, $idDetalle);

        return to_route('cliente.carrito.index')->with('success', 'Producto quitado del carrito.');
    }
}
