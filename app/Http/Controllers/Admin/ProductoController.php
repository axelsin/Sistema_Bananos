<?php

namespace App\Http\Controllers\Admin;

use App\DAO\Contracts\CategoriaDAO;
use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\CambiarDisponibilidadRequest;
use App\Http\Requests\Inventario\ConsultarSedeRequest;
use App\Http\Requests\Inventario\GuardarProductoRequest;
use App\Http\Requests\Inventario\ListarProductosRequest;
use App\Models\Sede;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/** Productos y su stock por sede (A02 y A03). */
class ProductoController extends Controller
{
    public function __construct(
        private ProductoDAO $productos,
        private CategoriaDAO $categorias,
        private InventarioDAO $inventarios,
        private SedeDAO $sedes,
    ) {}

    public function index(ListarProductosRequest $request): View
    {
        $filtros = $request->validated();
        $sedes = $this->sedes->listar();
        $sede = $this->elegirSede($sedes, $filtros['sede'] ?? null);
        $alertas = $this->inventarios->listarAlertas();

        $ids = empty($filtros['solo_alertas']) ? null : array_column(
            array_filter($alertas, fn (array $alerta) => $alerta['id_sede'] === $sede?->id_sede),
            'id_producto',
        );

        $productos = $this->productos->paginar(
            buscar: $filtros['buscar'] ?? null,
            idCategoria: isset($filtros['categoria']) ? (int) $filtros['categoria'] : null,
            disponible: isset($filtros['disponible']) ? (bool) $filtros['disponible'] : null,
            ids: $ids,
            pagina: (int) ($filtros['page'] ?? 1),
        );

        return view('admin.productos.index', [
            'productos' => $productos->appends($filtros),
            'categorias' => $this->categorias->listar(),
            'sedes' => $sedes,
            'sede' => $sede,
            'existencias' => $sede === null ? [] : $this->inventarios->listarExistencias($sede->id_sede),
            'alertas' => $alertas,
            'filtros' => $filtros,
        ]);
    }

    public function create(): View
    {
        return view('admin.productos.crear', ['categorias' => $this->categorias->listar()]);
    }

    public function store(GuardarProductoRequest $request): RedirectResponse
    {
        try {
            $producto = $this->productos->crear(
                $this->datos($request),
                $request->user()->id_usuario,
                $this->imagen($request),
            );
        } catch (NombreDuplicadoException $error) {
            throw ValidationException::withMessages(['nombre' => $error->getMessage()]);
        }

        return redirect()
            ->to(route('admin.productos.edit', ['idProducto' => $producto->id_producto]).'#stock')
            ->with('success', 'Se creó el producto con stock 0. Registra las existencias de cada sede.');
    }

    public function update(GuardarProductoRequest $request, int $idProducto): RedirectResponse
    {
        try {
            $this->productos->actualizar(
                $idProducto,
                $this->datos($request),
                $request->user()->id_usuario,
                $this->imagen($request),
                (bool) $request->validated('quitar_imagen', false),
            );
        } catch (NombreDuplicadoException $error) {
            throw ValidationException::withMessages(['nombre' => $error->getMessage()]);
        }

        return back()->with('success', 'Se guardó el producto.');
    }

    public function cambiarDisponibilidad(CambiarDisponibilidadRequest $request, int $idProducto): RedirectResponse
    {
        $disponible = (bool) $request->validated('disponible');
        $this->productos->actualizar($idProducto, ['disponible' => $disponible], $request->user()->id_usuario);

        return back()->with('success', $disponible
            ? 'El producto vuelve a estar en la carta de todas las sedes.'
            : 'El producto ya no está en la carta de ninguna sede.');
    }

    public function edit(ConsultarSedeRequest $request, int $idProducto): View
    {
        $producto = $this->productos->buscar($idProducto) ?? abort(404);
        $sedes = $this->sedes->listar();
        $sede = $this->elegirSede($sedes, $request->validated('sede'));
        $fila = $sede === null ? null : $this->inventarios->buscar($sede->id_sede, $idProducto);

        return view('admin.productos.editar', [
            'producto' => $producto,
            'categorias' => $this->categorias->listar(),
            'sedes' => $sedes,
            'sede' => $sede,
            'stock' => $fila->stock ?? 0,
            'minimo' => $fila->stock_minimo ?? InventarioDAO::MINIMO_POR_DEFECTO,
        ]);
    }

    /** @return array<string, mixed> */
    private function datos(GuardarProductoRequest $request): array
    {
        return Arr::except($request->validated(), ['imagen', 'quitar_imagen']);
    }

    /** @return array{contenido:string,mime:string}|null */
    private function imagen(GuardarProductoRequest $request): ?array
    {
        $archivo = $request->validated('imagen');

        // getMimeType() revisa el contenido; getClientMimeType() solo repite lo que dice el navegador.
        return $archivo === null ? null : ['contenido' => $archivo->get(), 'mime' => $archivo->getMimeType()];
    }

    /**
     * Si no se indica una sede, usa la primera activa.
     *
     * @param  Collection<int, Sede>  $sedes
     */
    private function elegirSede(Collection $sedes, int|string|null $idSede): ?Sede
    {
        return $idSede === null
            ? $sedes->firstWhere('activa', true)
            : $sedes->firstWhere('id_sede', (int) $idSede) ?? abort(404);
    }
}
