<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\InventarioDAO;
use App\Enums\EstadoPedido;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\DetallePedido;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use LogicException;

class EloquentInventarioDAO extends EloquentDAO implements InventarioDAO
{
    /** Máximo de INT en PostgreSQL. */
    private const STOCK_MAXIMO = 2147483647;

    public function buscar(int $idSede, int $idProducto): ?Inventario
    {
        return Inventario::where('id_sede', $idSede)->where('id_producto', $idProducto)->first();
    }

    public function listarPorSede(int $idSede): Collection
    {
        return Inventario::with('producto.categoria')
            ->where('id_sede', $idSede)
            ->orderBy('id_producto')
            ->get();
    }

    public function consultarFaltantes(int $idSede, array $cantidades): array
    {
        if ($cantidades === []) {
            throw new OperacionInventarioInvalidaException('No hay productos para revisar.');
        }

        foreach ($cantidades as $idProducto => $cantidad) {
            if (! is_int($idProducto) || $idProducto < 1 || ! is_int($cantidad) || $cantidad < 1) {
                throw new OperacionInventarioInvalidaException('La cantidad de cada producto debe ser mayor que 0.');
            }
        }

        $ids = array_keys($cantidades);
        $sedeActiva = Sede::whereKey($idSede)->where('activa', true)->exists();
        $nombres = Producto::whereKey($ids)->pluck('nombre', 'id_producto');
        $visibles = Producto::query()->visibleEnMenu()->whereKey($ids)->pluck('id_producto')->flip();
        $stocks = Inventario::where('id_sede', $idSede)->whereIn('id_producto', $ids)->pluck('stock', 'id_producto');

        $faltantes = [];
        foreach ($cantidades as $idProducto => $solicitado) {
            $nombre = $nombres[$idProducto] ?? 'Producto no encontrado';
            $stock = $stocks[$idProducto] ?? 0;

            if (! $sedeActiva) {
                $faltantes[] = $this->faltante($idProducto, $nombre, $solicitado, 0, 'sede_inactiva');
            }
            if (! $visibles->has($idProducto)) {
                $faltantes[] = $this->faltante($idProducto, $nombre, $solicitado, 0, 'producto_no_disponible');
            }
            if ($stock < $solicitado) {
                $faltantes[] = $this->faltante($idProducto, $nombre, $solicitado, $stock, 'stock_insuficiente');
            }
        }

        return $faltantes;
    }

    public function descontarPorPedido(int $idPedido, ?int $idActor): bool
    {
        $this->exigirTransaccion();
        $pedido = $this->bloquearPedido($idPedido);

        // Va antes de revisar el estado, para poder repetir la confirmación de un pago.
        if ($this->tieneMovimiento($idPedido, TipoMovimientoInventario::Venta)) {
            return false;
        }

        if ($pedido->estado !== EstadoPedido::PendientePago) {
            throw new OperacionInventarioInvalidaException('Solo se descuenta el stock de un pedido pendiente de pago.');
        }

        if ($pedido->id_sede === null) {
            throw new OperacionInventarioInvalidaException('El pedido no tiene sede.');
        }

        // Un producto puede estar en varias líneas con distinta personalización.
        $cantidades = DetallePedido::where('id_pedido', $idPedido)
            ->groupBy('id_producto')
            ->selectRaw('id_producto, SUM(cantidad) AS unidades')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $fila) => [(int) $fila->id_producto => (int) $fila->unidades]);

        if ($cantidades->isEmpty()) {
            throw new OperacionInventarioInvalidaException('El pedido no tiene productos.');
        }

        $filas = Inventario::where('id_sede', $pedido->id_sede)
            ->whereIn('id_producto', $cantidades->keys())
            ->orderBy('id_inventario')
            ->lockForUpdate()
            ->get()
            ->keyBy('id_producto');

        // Primero se revisa todo y solo después se escribe. Si no hay fila, el stock es 0.
        $escasos = $cantidades->filter(fn (int $unidades, int $id) => ($filas->get($id)->stock ?? 0) < $unidades);

        if ($escasos->isNotEmpty()) {
            $nombres = Producto::whereKey($escasos->keys())->pluck('nombre', 'id_producto');

            throw new StockInsuficienteException($escasos->map(fn (int $unidades, int $id) => $this->faltante(
                $id,
                $nombres[$id],
                $unidades,
                $filas->get($id)->stock ?? 0,
                'stock_insuficiente',
            ))->values()->all());
        }

        foreach ($filas as $fila) {
            $this->aplicar($fila, TipoMovimientoInventario::Venta, -$cantidades[$fila->id_producto], [
                'id_pedido' => $idPedido,
                'id_usuario' => $idActor,
            ]);
        }

        return true;
    }

    public function devolverPorPedido(int $idPedido, ?int $idActor): bool
    {
        $this->exigirTransaccion();
        $pedido = $this->bloquearPedido($idPedido);

        if (! $pedido->estado->devuelveStockAlCancelar()
            || $this->tieneMovimiento($idPedido, TipoMovimientoInventario::Devolucion)) {
            return false;
        }

        // Se devuelve justo lo que se descontó, sin volver a calcularlo.
        $ventas = MovimientoInventario::where('id_pedido', $idPedido)
            ->where('tipo', TipoMovimientoInventario::Venta)
            ->pluck('cantidad', 'id_inventario');

        if ($ventas->isEmpty()) {
            Log::warning('Se cancela un pedido recibido que no había descontado stock.', ['id_pedido' => $idPedido]);

            return false;
        }

        $filas = Inventario::whereKey($ventas->keys())
            ->orderBy('id_inventario')
            ->lockForUpdate()
            ->get();

        foreach ($filas as $fila) {
            $this->aplicar($fila, TipoMovimientoInventario::Devolucion, -$ventas[$fila->id_inventario], [
                'id_pedido' => $idPedido,
                'id_usuario' => $idActor,
            ]);
        }

        return true;
    }

    private function bloquearPedido(int $idPedido): Pedido
    {
        return Pedido::whereKey($idPedido)->lockForUpdate()->first()
            ?? throw new OperacionInventarioInvalidaException('No se encontró el pedido.');
    }

    private function tieneMovimiento(int $idPedido, TipoMovimientoInventario $tipo): bool
    {
        return MovimientoInventario::where('id_pedido', $idPedido)->where('tipo', $tipo)->exists();
    }

    /**
     * Cambia el stock de una fila ya bloqueada y registra el movimiento.
     *
     * @param  int  $cantidad  positiva si entra y negativa si sale
     * @param  array<string, mixed>  $datos
     */
    private function aplicar(
        Inventario $fila,
        TipoMovimientoInventario $tipo,
        int $cantidad,
        array $datos,
    ): MovimientoInventario {
        $resultado = $fila->stock + $cantidad;

        if ($resultado > self::STOCK_MAXIMO) {
            throw new OperacionInventarioInvalidaException('El stock resultante es demasiado grande.');
        }

        $consulta = Inventario::whereKey($fila->id_inventario);
        $cambiadas = $cantidad < 0
            ? $consulta->where('stock', '>=', -$cantidad)->decrement('stock', -$cantidad)
            : $consulta->increment('stock', $cantidad);

        if ($cambiadas !== 1) {
            throw new LogicException("No se pudo cambiar el stock de la fila {$fila->id_inventario}.");
        }

        $movimiento = new MovimientoInventario;
        $movimiento->forceFill($datos + [
            'id_inventario' => $fila->id_inventario,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'stock_resultante' => $resultado,
        ])->save();

        return $movimiento->refresh();
    }

    /** @return array{id_producto:int,nombre:string,solicitado:int,disponible:int,motivo:string} */
    private function faltante(int $idProducto, string $nombre, int $solicitado, int $disponible, string $motivo): array
    {
        return [
            'id_producto' => $idProducto,
            'nombre' => $nombre,
            'solicitado' => $solicitado,
            'disponible' => $disponible,
            'motivo' => $motivo,
        ];
    }
}
