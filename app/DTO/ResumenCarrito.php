<?php

namespace App\DTO;

use App\Models\Carrito;
use App\Models\Concerns\ManejaCentavos;
use App\Models\DetalleCarrito;

/**
 * Precios actuales y problemas de un carrito (C05 y C06). Solo sirve para mostrarlo y
 * revisarlo: los precios del pedido los guarda PostgreSQL al confirmar.
 */
final readonly class ResumenCarrito
{
    use ManejaCentavos;

    /**
     * @param  list<array{detalle: DetalleCarrito, precio_unitario: string, subtotal: string, problemas: list<string>}>  $lineas
     * @param  list<string>  $problemas  Todos los problemas, sin repetir.
     */
    private function __construct(
        public array $lineas,
        public string $subtotal,
        public array $problemas,
    ) {}

    /**
     * El mismo producto puede estar en varias líneas: el stock se revisa con la suma.
     *
     * @param  iterable<DetalleCarrito>  $detalles
     * @return array<int, int> id_producto => unidades
     */
    public static function cantidades(iterable $detalles): array
    {
        $cantidades = [];
        foreach ($detalles as $detalle) {
            $cantidades[$detalle->id_producto] = ($cantidades[$detalle->id_producto] ?? 0) + $detalle->cantidad;
        }

        return $cantidades;
    }

    /**
     * El carrito debe tener cargados detalles.producto y detalles.adiciones.
     *
     * @param  list<array{id_producto: int, nombre: string, solicitado: int, disponible: int, motivo: string}>  $faltantes
     */
    public static function crear(Carrito $carrito, array $faltantes): self
    {
        $sinStock = [];
        foreach ($faltantes as $faltante) {
            $sinStock[$faltante['id_producto']][] = self::mensajeFaltante($faltante);
        }

        $lineas = [];
        $total = 0;
        foreach ($carrito->detalles->sortBy('id_detalle_carrito') as $detalle) {
            $unitario = self::aCentavos($detalle->producto->precio);
            $problemas = Personalizacion::desdeLinea($detalle)->problemasPara($detalle->producto);

            foreach ($detalle->adiciones as $adicion) {
                $unitario += self::aCentavos($adicion->precio);
                if (! $adicion->activa) {
                    $problemas[] = "La adición {$adicion->nombre} ya no está disponible.";
                }
            }

            array_push($problemas, ...($sinStock[$detalle->id_producto] ?? []));

            $total += $unitario * $detalle->cantidad;
            $lineas[] = [
                'detalle' => $detalle,
                'precio_unitario' => self::aDecimal($unitario),
                'subtotal' => self::aDecimal($unitario * $detalle->cantidad),
                'problemas' => $problemas,
            ];
        }

        return new self(
            $lineas,
            self::aDecimal($total),
            array_values(array_unique(array_merge(...array_column($lineas, 'problemas')))),
        );
    }

    public function puedeConfirmarse(): bool
    {
        return $this->lineas !== [] && $this->problemas === [];
    }

    /** @param array{id_producto: int, nombre: string, solicitado: int, disponible: int, motivo: string} $faltante */
    public static function mensajeFaltante(array $faltante): string
    {
        return match (true) {
            $faltante['motivo'] === 'sede_inactiva' => 'La sede no está atendiendo. Elige otra.',
            $faltante['motivo'] === 'producto_no_disponible' => "{$faltante['nombre']} ya no está en la carta.",
            $faltante['disponible'] > 0 => "De {$faltante['nombre']} solo quedan {$faltante['disponible']} y pides {$faltante['solicitado']}.",
            default => "{$faltante['nombre']} está agotado en esta sede.",
        };
    }
}
