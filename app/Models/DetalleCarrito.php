<?php

namespace App\Models;

use App\Enums\NivelAzucar;
use App\Enums\TipoLeche;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/** Línea del carrito: un producto con su personalización. */
class DetalleCarrito extends Model
{
    protected $table = 'detalle_carrito';

    protected $primaryKey = 'id_detalle_carrito';

    public $timestamps = false;

    protected $fillable = ['id_producto', 'cantidad', 'nivel_azucar', 'tipo_leche', 'observacion'];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'nivel_azucar' => NivelAzucar::class,
            'tipo_leche' => TipoLeche::class,
        ];
    }

    /**
     * Clave que identifica una personalización. Si dos líneas del mismo producto tienen
     * la misma clave, se juntan. No importa el orden de las adiciones; tampoco las
     * mayúsculas ni los espacios de más en la observación.
     *
     * @param  array<int|string>  $idsAdicion
     */
    public static function clavePersonalizacion(
        ?NivelAzucar $azucar,
        ?TipoLeche $leche,
        array $idsAdicion = [],
        ?string $observacion = null,
    ): string {
        $ids = array_values(array_unique(array_map('intval', $idsAdicion)));
        sort($ids);

        $nota = mb_strtolower(Str::squish($observacion ?? ''));

        return hash('sha256', json_encode(
            [$azucar?->value, $leche?->value, $ids, $nota === '' ? null : $nota],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        ));
    }

    /** @return BelongsTo<Carrito, $this> */
    public function carrito(): BelongsTo
    {
        return $this->belongsTo(Carrito::class, 'id_carrito', 'id_carrito');
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }

    /** @return BelongsToMany<Adicion, $this> */
    public function adiciones(): BelongsToMany
    {
        return $this->belongsToMany(Adicion::class, 'detalle_carrito_adicion', 'id_detalle_carrito', 'id_adicion', 'id_detalle_carrito', 'id_adicion');
    }
}
