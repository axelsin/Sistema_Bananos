<?php

namespace App\Http\Controllers\Cliente;

use App\DAO\Contracts\AdicionDAO;
use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\ProductoDAO;
use App\Enums\NivelAzucar;
use App\Enums\TipoLeche;
use App\Http\Controllers\Cliente\Concerns\ExigeSede;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\FiltrarMenuRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** RF-02: carta de la sede elegida (C03) y detalle de un producto (C04). */
class MenuController extends Controller
{
    use ExigeSede;

    public function __construct(
        private readonly CarritoDAO $carritos,
        private readonly ProductoDAO $productos,
        private readonly AdicionDAO $adiciones,
    ) {}

    public function index(FiltrarMenuRequest $request): View|RedirectResponse
    {
        $carrito = $this->carritos->buscarActivoConSede($request->user()->id_usuario);
        if (! $this->tieneSede($carrito)) {
            return $this->pedirSede($carrito);
        }

        $categorias = $this->productos->menuPorSede($carrito->id_sede);
        $idCategoria = $request->validated('categoria');

        return view('cliente.menu.index', [
            'sede' => $carrito->sede,
            'categorias' => $categorias,
            'idCategoria' => $idCategoria === null ? null : (int) $idCategoria,
            'visibles' => $idCategoria === null
                ? $categorias
                : $categorias->where('id_categoria', (int) $idCategoria),
        ]);
    }

    public function show(Request $request, int $idProducto): View|RedirectResponse
    {
        $carrito = $this->carritos->buscarActivoConSede($request->user()->id_usuario);
        if (! $this->tieneSede($carrito)) {
            return $this->pedirSede($carrito);
        }

        $producto = $this->productos->buscarParaMenu($idProducto, $carrito->id_sede);
        abort_if($producto === null, 404);

        return view('cliente.menu.show', [
            'sede' => $carrito->sede,
            'producto' => $producto,
            'nivelesAzucar' => NivelAzucar::cases(),
            'tiposLeche' => TipoLeche::cases(),
            'adiciones' => $producto->permite_adiciones ? $this->adiciones->listarActivas() : collect(),
        ]);
    }
}
