<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\AdicionDAO;
use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\DireccionDAO;
use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\DTO\Personalizacion;
use App\DTO\ResumenCarrito;
use App\Enums\EstadoPedido;
use App\Enums\TipoEntrega;
use App\Exceptions\Cliente\CarritoException;
use App\Exceptions\Cliente\SedeNoValidaException;
use App\Models\Carrito;
use App\Models\DetalleCarrito;
use App\Models\DetallePedido;
use App\Models\Direccion;
use App\Models\Pedido;
use App\Models\Sede;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class EloquentCarritoDAO extends EloquentDAO implements CarritoDAO
{
    /** Máximo de unidades en una línea, también después de juntar dos iguales. */
    private const MAXIMO_POR_LINEA = 20;

    public function __construct(
        private readonly AdicionDAO $adiciones,
        private readonly DireccionDAO $direcciones,
        private readonly InventarioDAO $inventario,
        private readonly ProductoDAO $productos,
        private readonly SedeDAO $sedes,
    ) {}

    public function buscarActivo(int $idUsuario): ?Carrito
    {
        return Carrito::with(['sede', 'detalles.producto.categoria', 'detalles.adiciones'])
            ->where('id_usuario', $idUsuario)
            ->where('activo', true)
            ->first();
    }

    public function buscarActivoConSede(int $idUsuario): ?Carrito
    {
        return Carrito::with('sede')
            ->where('id_usuario', $idUsuario)
            ->where('activo', true)
            ->first();
    }

    public function resumir(Carrito $carrito): ResumenCarrito
    {
        // Sin productos o sin una sede activa no hay stock que revisar.
        $faltantes = $carrito->sede?->activa && $carrito->detalles->isNotEmpty()
            ? $this->inventario->consultarFaltantes($carrito->id_sede, ResumenCarrito::cantidades($carrito->detalles))
            : [];

        return ResumenCarrito::crear($carrito, $faltantes);
    }

    public function elegirSede(int $idUsuario, int $idSede): Carrito
    {
        return $this->transaccion($idUsuario, function () use ($idUsuario, $idSede) {
            $this->sedeActiva($idSede);

            $carrito = $this->crearYBloquearActivo($idUsuario, $idSede);
            $carrito->id_sede = $idSede;
            $carrito->save();

            return $carrito->refresh();
        });
    }

    public function agregar(int $idUsuario, array $datos): DetalleCarrito
    {
        return $this->transaccion($idUsuario, function () use ($idUsuario, $datos) {
            // Sin carrito activo no hay sede elegida: el carrito se crea al elegirla.
            $carrito = $this->bloquearActivo($idUsuario) ?? throw SedeNoValidaException::sinElegir();
            $sede = $this->sedeDelCarrito($carrito);
            if ($sede->id_sede !== (int) $datos['id_sede']) {
                throw SedeNoValidaException::cambiada();
            }

            $producto = $this->productos->buscarParaMenu((int) $datos['id_producto'], $sede->id_sede)
                ?? throw new CarritoException('Este producto no está en la carta de la sede.');

            $personalizacion = Personalizacion::desdeDatos($datos);
            $ids = $personalizacion->idsAdicion;
            $problemas = $personalizacion->problemasPara($producto);
            if ($ids !== [] && $this->adiciones->buscarActivas($ids)->count() !== count($ids)) {
                $problemas[] = 'Una de las adiciones ya no está disponible.';
            }
            if ($problemas !== []) {
                throw new CarritoException(...$problemas);
            }

            $linea = DetalleCarrito::where('id_carrito', $carrito->id_carrito)
                ->where('id_producto', $producto->id_producto)
                ->where('clave_personalizacion', $personalizacion->clave())
                ->first();
            $cantidad = ($linea->cantidad ?? 0) + (int) $datos['cantidad'];
            $this->exigirCantidad($carrito, $sede, $producto->id_producto, $cantidad, $linea?->id_detalle_carrito);

            if ($linea !== null) {
                $linea->cantidad = $cantidad;
                $linea->save();

                return $linea->refresh();
            }

            $linea = new DetalleCarrito([
                'id_producto' => $producto->id_producto,
                'cantidad' => $cantidad,
                'nivel_azucar' => $personalizacion->azucar,
                'tipo_leche' => $personalizacion->leche,
                'observacion' => $personalizacion->observacion,
            ]);
            $linea->id_carrito = $carrito->id_carrito;
            $linea->clave_personalizacion = $personalizacion->clave();
            $linea->save();
            $linea->adiciones()->attach($ids);

            return $linea->refresh();
        });
    }

    public function actualizarCantidad(int $idUsuario, int $idDetalle, int $cantidad): DetalleCarrito
    {
        return $this->transaccion($idUsuario, function () use ($idUsuario, $idDetalle, $cantidad) {
            [$carrito, $linea] = $this->bloquearLinea($idUsuario, $idDetalle);
            $this->exigirCantidad(
                $carrito, $this->sedeDelCarrito($carrito), $linea->id_producto, $cantidad, $linea->id_detalle_carrito,
            );

            $linea->cantidad = $cantidad;
            $linea->save();

            return $linea->refresh();
        });
    }

    public function quitar(int $idUsuario, int $idDetalle): void
    {
        $this->transaccion($idUsuario, function () use ($idUsuario, $idDetalle) {
            [, $linea] = $this->bloquearLinea($idUsuario, $idDetalle);
            $linea->delete();
        });
    }

    public function confirmar(int $idUsuario, int $idCarrito, array $datos): Pedido
    {
        return $this->transaccion($idUsuario, function () use ($idUsuario, $idCarrito, $datos) {
            $carrito = Carrito::where('id_usuario', $idUsuario)->lockForUpdate()->findOrFail($idCarrito);

            // Va antes de cualquier otra revisión: así se puede repetir la confirmación.
            if (! $carrito->activo) {
                return Pedido::where('id_usuario', $idUsuario)->where('id_carrito', $idCarrito)->first()
                    ?? throw new CarritoException('Este carrito ya no está activo.');
            }

            // Se leen después de bloquear el carrito, porque todo cambio pasa por ese bloqueo.
            $carrito->load(['sede', 'detalles.producto', 'detalles.adiciones']);
            $this->exigirConfirmable($carrito, (int) $datos['id_sede']);

            $pedido = $this->crearPedido($carrito, $datos);
            foreach ($carrito->detalles->sortBy('id_detalle_carrito') as $detalle) {
                $linea = new DetallePedido([
                    'id_producto' => $detalle->id_producto,
                    'cantidad' => $detalle->cantidad,
                    'nivel_azucar' => $detalle->nivel_azucar,
                    'tipo_leche' => $detalle->tipo_leche,
                    'observacion' => $detalle->observacion,
                ]);
                $linea->id_pedido = $pedido->id_pedido;
                $linea->save();

                // Solo los ids: los triggers guardan los nombres y los precios.
                foreach ($detalle->adiciones as $adicion) {
                    $linea->adiciones()->attach($adicion->id_adicion);
                }
            }

            // Calcula el total antes del commit (ver la sección 2 del plan).
            DB::statement('SET CONSTRAINTS public.trg_detalle_recalcular IMMEDIATE');
            DB::statement('SET CONSTRAINTS public.trg_detalle_recalcular DEFERRED');

            $pedido->refresh();
            if ($pedido->total === '0.00') {
                throw new CarritoException('El total del pedido no puede ser S/ 0.00.');
            }

            $carrito->activo = false;
            $carrito->save();

            return $pedido;
        });
    }

    /** Dos peticiones pueden crear el carrito a la vez: la base solo permite uno activo. */
    private function crearYBloquearActivo(int $idUsuario, int $idSede): Carrito
    {
        // Se repite si otra petición confirma el carrito entre la creación y el bloqueo.
        for ($intento = 1; $intento <= 3; $intento++) {
            Carrito::query()->insertOrIgnore(['id_usuario' => $idUsuario, 'id_sede' => $idSede, 'activo' => true]);

            $carrito = $this->bloquearActivo($idUsuario);
            if ($carrito !== null) {
                return $carrito;
            }
        }

        throw new CarritoException('Tu carrito cambió en otra pestaña. Inténtalo otra vez.');
    }

    private function bloquearActivo(int $idUsuario): ?Carrito
    {
        return Carrito::where('id_usuario', $idUsuario)->where('activo', true)->lockForUpdate()->first();
    }

    /**
     * Responde 404 si la línea no está en el carrito activo del usuario.
     *
     * @return array{Carrito, DetalleCarrito}
     */
    private function bloquearLinea(int $idUsuario, int $idDetalle): array
    {
        $carrito = $this->bloquearActivo($idUsuario)
            ?? throw (new ModelNotFoundException)->setModel(DetalleCarrito::class, [$idDetalle]);

        return [
            $carrito,
            DetalleCarrito::where('id_carrito', $carrito->id_carrito)->findOrFail($idDetalle),
        ];
    }

    private function sedeActiva(int $idSede): Sede
    {
        $sede = $this->sedes->buscar($idSede);

        return $sede?->activa ? $sede : throw SedeNoValidaException::inactiva();
    }

    private function sedeDelCarrito(Carrito $carrito): Sede
    {
        return $this->sedeActiva($carrito->id_sede ?? throw SedeNoValidaException::sinElegir());
    }

    /** Revisa el máximo de la línea y el stock con la suma de todas las líneas del producto. */
    private function exigirCantidad(
        Carrito $carrito,
        Sede $sede,
        int $idProducto,
        int $cantidad,
        ?int $idDetalle,
    ): void {
        if ($cantidad > self::MAXIMO_POR_LINEA) {
            throw new CarritoException(
                'Puedes pedir hasta '.self::MAXIMO_POR_LINEA.' unidades iguales. Revisa las que ya están en tu carrito.',
            );
        }

        $otras = (int) DetalleCarrito::where('id_carrito', $carrito->id_carrito)
            ->where('id_producto', $idProducto)
            ->when($idDetalle !== null, fn ($consulta) => $consulta->whereKeyNot($idDetalle))
            ->sum('cantidad');

        $faltantes = $this->inventario->consultarFaltantes($sede->id_sede, [$idProducto => $otras + $cantidad]);
        if ($faltantes !== []) {
            throw new CarritoException(...array_map(ResumenCarrito::mensajeFaltante(...), $faltantes));
        }
    }

    /** Muestra todos los problemas juntos para no corregirlos de uno en uno. */
    private function exigirConfirmable(Carrito $carrito, int $idSede): void
    {
        $problemas = [];

        if ($carrito->sede === null) {
            $problemas[] = SedeNoValidaException::sinElegir()->getMessage();
        } elseif ($carrito->id_sede !== $idSede) {
            $problemas[] = SedeNoValidaException::cambiada()->getMessage();
        }
        if ($carrito->sede?->activa === false) {
            $problemas[] = SedeNoValidaException::inactiva()->getMessage();
        }

        if ($carrito->detalles->isEmpty()) {
            $problemas[] = 'Tu carrito está vacío.';
        }
        array_push($problemas, ...$this->resumir($carrito)->problemas);

        if ($problemas !== []) {
            throw new CarritoException(...$problemas);
        }
    }

    /** @param array<string, mixed> $datos */
    private function crearPedido(Carrito $carrito, array $datos): Pedido
    {
        $tipo = TipoEntrega::from($datos['tipo_entrega']);
        $direccion = $tipo === TipoEntrega::Domicilio ? $this->resolverDireccion($carrito->id_usuario, $datos) : null;

        $pedido = new Pedido([
            'id_direccion' => $direccion?->id_direccion,
            'direccion_entrega' => $direccion === null ? null : $this->textoDireccion($direccion),
            'tipo_entrega' => $tipo,
            'observaciones' => $datos['observaciones'] ?? null,
        ]);
        $pedido->id_usuario = $carrito->id_usuario;
        $pedido->id_sede = $carrito->id_sede;
        $pedido->id_carrito = $carrito->id_carrito;
        $pedido->estado = EstadoPedido::PendientePago;
        $pedido->costo_envio = $direccion === null ? '0.00' : $carrito->sede->tarifa_envio;
        $pedido->save();

        return $pedido;
    }

    /** @param array<string, mixed> $datos */
    private function resolverDireccion(int $idUsuario, array $datos): Direccion
    {
        if (! isset($datos['id_direccion'])) {
            return $this->direcciones->crear($idUsuario, $datos['nueva_direccion']);
        }

        return $this->direcciones->buscarDeUsuario((int) $datos['id_direccion'], $idUsuario)
            ?? throw (new ModelNotFoundException)->setModel(Direccion::class, [$datos['id_direccion']]);
    }

    /** Copia que no cambia aunque después se edite la dirección. */
    private function textoDireccion(Direccion $direccion): string
    {
        return implode(', ', array_filter([
            $direccion->direccion,
            $direccion->distrito,
            $direccion->referencia === null ? null : "Ref.: {$direccion->referencia}",
        ], fn (?string $parte) => $parte !== null && $parte !== ''));
    }
}
