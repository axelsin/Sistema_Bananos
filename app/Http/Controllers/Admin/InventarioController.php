<?php

namespace App\Http\Controllers\Admin;

use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\ActualizarStockMinimoRequest;
use App\Http\Requests\Inventario\ConsultarSedeRequest;
use App\Http\Requests\Inventario\RegistrarConteoRequest;
use App\Http\Requests\Inventario\RegistrarMovimientoRequest;
use App\Support\EstadoStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** Stock de cada sede (A02 y A03). */
class InventarioController extends Controller
{
    private const REPETIDO = 'Este cambio ya estaba registrado; no se aplicó otra vez.';

    public function __construct(
        private InventarioDAO $inventarios,
        private ProductoDAO $productos,
        private SedeDAO $sedes,
    ) {}

    /** A02 consulta estos datos cada 15 s. */
    public function estado(ConsultarSedeRequest $request): JsonResponse
    {
        $idSede = (int) $request->validated('sede');
        abort_if($this->sedes->buscar($idSede) === null, 404);

        $productos = [];
        foreach ($this->inventarios->listarExistencias($idSede) as $idProducto => $fila) {
            $productos[] = ['id_producto' => $idProducto] + $fila + $this->describir($fila);
        }

        $alertas = array_map(fn (array $alerta) => $alerta + $this->describir($alerta) + [
            'url' => route('admin.productos.edit', ['idProducto' => $alerta['id_producto'], 'sede' => $alerta['id_sede']]).'#stock',
        ], $this->inventarios->listarAlertas());

        return response()
            ->json(['id_sede' => $idSede, 'productos' => $productos, 'alertas' => $alertas])
            ->header('Cache-Control', 'no-store');
    }

    public function registrarMovimiento(RegistrarMovimientoRequest $request, int $idSede, int $idProducto): RedirectResponse
    {
        $this->comprobarQueExisten($idSede, $idProducto);
        $datos = $request->validated();

        try {
            $movimiento = $this->inventarios->registrarMovimiento(
                $idSede,
                $idProducto,
                TipoMovimientoInventario::from($datos['tipo']),
                (int) $datos['unidades'],
                $datos['motivo'],
                $datos['clave_operacion'],
                $request->user()->id_usuario,
            );
        } catch (StockInsuficienteException $error) {
            // No se guardó nada: se conserva lo escrito para corregir la cantidad.
            return $this->volver($idSede, $idProducto)->withInput()->with('error', $error->getMessage());
        }

        return $this->volver($idSede, $idProducto)
            ->with('success', $movimiento->wasRecentlyCreated ? 'Se registró el movimiento.' : self::REPETIDO);
    }

    /** Si el stock cambió, vuelve sin los datos enviados para que se cuente otra vez. */
    public function registrarConteo(RegistrarConteoRequest $request, int $idSede, int $idProducto): RedirectResponse
    {
        $this->comprobarQueExisten($idSede, $idProducto);
        $datos = $request->validated();

        $movimiento = $this->inventarios->registrarConteo(
            $idSede,
            $idProducto,
            (int) $datos['stock_contado'],
            (int) $datos['stock_esperado'],
            $datos['motivo'],
            $datos['clave_operacion'],
            $request->user()->id_usuario,
        );

        return $this->volver($idSede, $idProducto)->with('success', match (true) {
            $movimiento === null => 'El conteo coincide con el stock; no hubo cambios.',
            $movimiento->wasRecentlyCreated => 'Se ajustó el stock según el conteo.',
            default => self::REPETIDO,
        });
    }

    public function actualizarMinimo(ActualizarStockMinimoRequest $request, int $idSede, int $idProducto): RedirectResponse
    {
        $this->comprobarQueExisten($idSede, $idProducto);

        $this->inventarios->actualizarMinimo(
            $idSede,
            $idProducto,
            (int) $request->validated('stock_minimo'),
            $request->user()->id_usuario,
        );

        return $this->volver($idSede, $idProducto)->with('success', 'Se guardó el stock mínimo.');
    }

    private function comprobarQueExisten(int $idSede, int $idProducto): void
    {
        abort_if($this->sedes->buscar($idSede) === null || $this->productos->buscar($idProducto) === null, 404);
    }

    private function volver(int $idSede, int $idProducto): RedirectResponse
    {
        return redirect()->to(route('admin.productos.edit', ['idProducto' => $idProducto, 'sede' => $idSede]).'#stock');
    }

    /**
     * @param  array{stock:int,stock_minimo:int}  $fila
     * @return array{etiqueta:string,clase:string}
     */
    private function describir(array $fila): array
    {
        $estado = EstadoStock::desde($fila['stock'], $fila['stock_minimo']);

        return ['etiqueta' => $estado->etiqueta(), 'clase' => $estado->clase()];
    }
}
