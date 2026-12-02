<?php

namespace App\Http\Controllers\Admin;

use App\DAO\Contracts\CategoriaDAO;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\CambiarEstadoCategoriaRequest;
use App\Http\Requests\Inventario\GuardarCategoriaRequest;
use App\Http\Requests\Inventario\ListarCategoriasRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class CategoriaController extends Controller
{
    public function __construct(private CategoriaDAO $categorias) {}

    public function index(ListarCategoriasRequest $request): View
    {
        $filtros = $request->validated();

        return view('admin.categorias.index', [
            'categorias' => $this->categorias->listarConProductos(
                buscar: $filtros['buscar'] ?? null,
                activa: isset($filtros['activa']) ? (bool) $filtros['activa'] : null,
            ),
            'filtros' => $filtros,
        ]);
    }

    public function create(): View
    {
        return view('admin.categorias.formulario', ['categoria' => null]);
    }

    public function store(GuardarCategoriaRequest $request): RedirectResponse
    {
        try {
            $this->categorias->crear($request->validated(), $request->user()->id_usuario);
        } catch (NombreDuplicadoException $error) {
            throw ValidationException::withMessages(['nombre' => $error->getMessage()]);
        }

        return to_route('admin.categorias.index')->with('success', 'Se creó la categoría.');
    }

    public function edit(int $idCategoria): View
    {
        return view('admin.categorias.formulario', [
            'categoria' => $this->categorias->buscar($idCategoria) ?? abort(404),
        ]);
    }

    public function update(GuardarCategoriaRequest $request, int $idCategoria): RedirectResponse
    {
        try {
            $this->categorias->actualizar($idCategoria, $request->validated(), $request->user()->id_usuario);
        } catch (NombreDuplicadoException $error) {
            throw ValidationException::withMessages(['nombre' => $error->getMessage()]);
        }

        return to_route('admin.categorias.index')->with('success', 'Se guardó la categoría.');
    }

    /** No cambia sus productos: al activarla otra vez, vuelven a aparecer como estaban. */
    public function cambiarEstado(CambiarEstadoCategoriaRequest $request, int $idCategoria): RedirectResponse
    {
        $activa = (bool) $request->validated('activa');
        $this->categorias->actualizar($idCategoria, ['activa' => $activa], $request->user()->id_usuario);

        return back()->with('success', $activa
            ? 'La categoría está activa. Sus productos disponibles aparecen en la carta.'
            : 'La categoría está inactiva. Sus productos no aparecen en la carta.');
    }
}
