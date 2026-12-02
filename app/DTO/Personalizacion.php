<?php

namespace App\DTO;

use App\Enums\NivelAzucar;
use App\Enums\TipoLeche;
use App\Models\DetalleCarrito;
use App\Models\Producto;
use Illuminate\Support\Str;

/** Azúcar, leche, adiciones y observación de una línea del carrito. */
final readonly class Personalizacion
{
    /** @param list<int> $idsAdicion */
    public function __construct(
        public ?NivelAzucar $azucar = null,
        public ?TipoLeche $leche = null,
        public array $idsAdicion = [],
        public ?string $observacion = null,
    ) {}

    /** @param array<string, mixed> $datos Datos validados del formulario. */
    public static function desdeDatos(array $datos): self
    {
        $observacion = Str::squish($datos['observacion'] ?? '');

        return new self(
            isset($datos['nivel_azucar']) ? NivelAzucar::from($datos['nivel_azucar']) : null,
            isset($datos['tipo_leche']) ? TipoLeche::from($datos['tipo_leche']) : null,
            array_values(array_unique(array_map('intval', $datos['adiciones'] ?? []))),
            $observacion === '' ? null : $observacion,
        );
    }

    /** La línea debe tener cargadas sus adiciones. */
    public static function desdeLinea(DetalleCarrito $linea): self
    {
        return new self(
            $linea->nivel_azucar,
            $linea->tipo_leche,
            array_values($linea->adiciones->modelKeys()),
            $linea->observacion,
        );
    }

    public function clave(): string
    {
        return DetalleCarrito::clavePersonalizacion(
            $this->azucar, $this->leche, $this->idsAdicion, $this->observacion,
        );
    }

    /**
     * Si el producto permite azúcar o leche, hay que elegirla. Lo que no permite se rechaza.
     *
     * @return list<string>
     */
    public function problemasPara(Producto $producto): array
    {
        $problemas = [];

        if ($producto->permite_azucar && $this->azucar === null) {
            $problemas[] = "Elige el nivel de azúcar de {$producto->nombre}.";
        } elseif (! $producto->permite_azucar && $this->azucar !== null) {
            $problemas[] = "{$producto->nombre} no permite elegir el nivel de azúcar.";
        }

        if ($producto->permite_leche && $this->leche === null) {
            $problemas[] = "Elige el tipo de leche de {$producto->nombre}.";
        } elseif (! $producto->permite_leche && $this->leche !== null) {
            $problemas[] = "{$producto->nombre} no permite elegir el tipo de leche.";
        }

        if (! $producto->permite_adiciones && $this->idsAdicion !== []) {
            $problemas[] = "{$producto->nombre} no permite adiciones.";
        }

        return $problemas;
    }
}
