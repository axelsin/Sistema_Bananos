<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\InventarioDAO;
use App\Enums\EstadoPedido;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\InventarioDesactualizadoException;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\DetallePedido;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use LogicException;

class EloquentInventarioDAO extends EloquentDAO implements InventarioDAO
{
    /** Máximo de INT en PostgreSQL. */
    private const STOCK_MAXIMO = 2147483647;

    private const CLAVE_USADA = 'Este formulario ya se usó para otro cambio. Recarga la página e inténtalo otra vez.';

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

    public function listarExistencias(int $idSede): array
    {
        return $this->existencias()
            ->where('sede.id_sede', $idSede)
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $fila) => [(int) $fila->id_producto => [
                'stock' => (int) $fila->stock,
                'stock_minimo' => (int) $fila->stock_minimo,
            ]])
            ->all();
    }

    public function listarAlertas(): array
    {
        return $this->existencias()
            ->visibleEnMenu()
            ->where('sede.activa', true)
            ->whereRaw('COALESCE(inventario.stock, 0) <= COALESCE(inventario.stock_minimo, ?)', [self::MINIMO_POR_DEFECTO])
            ->orderBy('sede.nombre')
            ->orderBy('sede.id_sede')
            ->orderBy('producto.nombre')
            ->toBase()
            ->get()
            ->map(fn (object $fila) => [
                'id_sede' => (int) $fila->id_sede,
                'sede' => $fila->sede,
                'id_producto' => (int) $fila->id_producto,
                'nombre' => $fila->nombre,
                'stock' => (int) $fila->stock,
                'stock_minimo' => (int) $fila->stock_minimo,
            ])
            ->all();
    }

    public function crearFilas(int $idProducto): void
    {
        $this->exigirTransaccion();

        Inventario::insertOrIgnore(
            Sede::orderBy('id_sede')->pluck('id_sede')
                ->map(fn (int $idSede) => ['id_sede' => $idSede, 'id_producto' => $idProducto])
                ->all(),
        );
    }

    public function registrarInicial(int $idSede, int $idProducto, int $stock, int $minimo, string $motivo): bool
    {
        return $this->transaccion(null, function () use ($idSede, $idProducto, $stock, $minimo, $motivo) {
            $fila = $this->bloquearFila($idSede, $idProducto, $minimo);

            if ($stock < 1 || $fila->stock !== 0 || $fila->movimientos()->exists()) {
                return false;
            }

            $this->aplicar($fila, TipoMovimientoInventario::Inicial, $stock, ['motivo' => $motivo]);

            return true;
        });
    }

    public function registrarMovimiento(
        int $idSede,
        int $idProducto,
        TipoMovimientoInventario $tipo,
        int $unidades,
        string $motivo,
        string $claveOperacion,
        int $idActor,
    ): MovimientoInventario {
        if ($unidades < 1) {
            throw new OperacionInventarioInvalidaException('La cantidad debe ser mayor que 0.');
        }

        $cantidad = match ($tipo) {
            TipoMovimientoInventario::Reposicion => $unidades,
            TipoMovimientoInventario::Merma => -$unidades,
            default => throw new InvalidArgumentException("El tipo {$tipo->value} no se registra a mano."),
        };

        return $this->cambioManual($idSede, $idProducto, $idActor, function (Inventario $fila) use ($tipo, $cantidad, $motivo, $claveOperacion, $idActor) {
            // Primero la clave: al repetir una merma, el stock ya cambió.
            $anterior = $this->buscarRepetido($fila, $claveOperacion, $tipo, 'cantidad', $cantidad);

            if ($anterior !== null) {
                return $anterior;
            }

            if ($fila->stock + $cantidad < 0) {
                throw new StockInsuficienteException([$this->faltante(
                    $fila->id_producto,
                    Producto::whereKey($fila->id_producto)->value('nombre'),
                    -$cantidad,
                    $fila->stock,
                    'stock_insuficiente',
                )]);
            }

            return $this->aplicar($fila, $tipo, $cantidad, [
                'motivo' => $motivo,
                'clave_operacion' => $claveOperacion,
                'id_usuario' => $idActor,
            ]);
        });
    }

    public function registrarConteo(
        int $idSede,
        int $idProducto,
        int $stockContado,
        int $stockEsperado,
        string $motivo,
        string $claveOperacion,
        int $idActor,
    ): ?MovimientoInventario {
        if ($stockContado < 0) {
            throw new OperacionInventarioInvalidaException('El conteo no puede ser negativo.');
        }

        return $this->cambioManual($idSede, $idProducto, $idActor, function (Inventario $fila) use ($stockContado, $stockEsperado, $motivo, $claveOperacion, $idActor) {
            $tipo = TipoMovimientoInventario::Ajuste;
            $anterior = $this->buscarRepetido($fila, $claveOperacion, $tipo, 'stock_resultante', $stockContado);

            if ($anterior !== null) {
                return $anterior;
            }

            if ($fila->stock !== $stockEsperado) {
                throw new InventarioDesactualizadoException($fila->stock);
            }

            if ($fila->stock === $stockContado) {
                return null;
            }

            return $this->aplicar($fila, $tipo, $stockContado - $fila->stock, [
                'motivo' => $motivo,
                'clave_operacion' => $claveOperacion,
                'id_usuario' => $idActor,
            ]);
        });
    }

    public function actualizarMinimo(int $idSede, int $idProducto, int $minimo, int $idActor): void
    {
        $this->transaccion($idActor, function () use ($idSede, $idProducto, $minimo) {
            $fila = $this->bloquearFila($idSede, $idProducto);

            Inventario::whereKey($fila->id_inventario)->update(['stock_minimo' => $minimo]);
        });
    }

    /**
     * Una fila por sede y producto, aunque falte la de inventario.
     *
     * @return Builder<Producto>
     */
    private function existencias(): Builder
    {
        return Producto::query()
            ->crossJoin('sede')
            ->leftJoin('inventario', fn (JoinClause $union) => $union
                ->on('inventario.id_sede', '=', 'sede.id_sede')
                ->on('inventario.id_producto', '=', 'producto.id_producto'))
            ->select('sede.id_sede', 'sede.nombre AS sede', 'producto.id_producto', 'producto.nombre')
            ->selectRaw('COALESCE(inventario.stock, 0) AS stock')
            ->selectRaw('COALESCE(inventario.stock_minimo, ?) AS stock_minimo', [self::MINIMO_POR_DEFECTO]);
    }

    /**
     * @template T
     *
     * @param  Closure(Inventario): T  $operacion  recibe la fila ya bloqueada
     * @return T
     */
    private function cambioManual(int $idSede, int $idProducto, int $idActor, Closure $operacion): mixed
    {
        try {
            return $this->transaccion($idActor, fn () => $operacion($this->bloquearFila($idSede, $idProducto)));
        } catch (UniqueConstraintViolationException $error) {
            // Otra petición usó la misma clave en otra fila. Aquí ya se hizo el rollback.
            if (str_contains($error->getMessage(), 'movimiento_inventario_clave_operacion_key')) {
                throw new OperacionInventarioInvalidaException(self::CLAVE_USADA, 0, $error);
            }

            throw $error;
        }
    }

    /** Bloquea la fila y la crea si falta. Aunque dos peticiones la creen a la vez, queda una sola. */
    private function bloquearFila(int $idSede, int $idProducto, int $minimo = self::MINIMO_POR_DEFECTO): Inventario
    {
        $consulta = Inventario::where('id_sede', $idSede)->where('id_producto', $idProducto)->lockForUpdate();
        $fila = $consulta->first();

        if ($fila !== null) {
            return $fila;
        }

        Inventario::insertOrIgnore([
            'id_sede' => $idSede,
            'id_producto' => $idProducto,
            'stock_minimo' => $minimo,
        ]);

        return $consulta->firstOrFail();
    }

    private function buscarRepetido(
        Inventario $fila,
        string $claveOperacion,
        TipoMovimientoInventario $tipo,
        string $columna,
        int $valor,
    ): ?MovimientoInventario {
        $anterior = MovimientoInventario::where('clave_operacion', $claveOperacion)->first();

        if ($anterior !== null && (
            $anterior->id_inventario !== $fila->id_inventario
            || $anterior->tipo !== $tipo
            || $anterior->{$columna} !== $valor
        )) {
            throw new OperacionInventarioInvalidaException(self::CLAVE_USADA);
        }

        return $anterior;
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
