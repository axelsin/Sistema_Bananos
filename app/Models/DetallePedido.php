<?php

namespace App\Models;

use App\Enums\NivelAzucar;
use App\Enums\TipoLeche;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Línea del pedido. PostgreSQL guarda el nombre y los precios al comprar.
 * Subtotal = cantidad * (precio_unitario + precio_adiciones).
 */
class DetallePedido extends Model
{
    protected $table = 'detalle_pedido';

    protected $primaryKey = 'id_detalle';

    public $timestamps = false;

    protected $fillable = ['id_producto', 'cantidad', 'nivel_azucar', 'tipo_leche', 'observacion'];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'nivel_azucar' => NivelAzucar::class,
            'tipo_leche' => TipoLeche::class,
            'precio_unitario' => 'decimal:2',
            'precio_adiciones' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Pedido, $this> */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido', 'id_pedido');
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }

    /** @return BelongsToMany<Adicion, $this> */
    public function adiciones(): BelongsToMany
    {
        return $this->belongsToMany(Adicion::class, 'detalle_pedido_adicion', 'id_detalle', 'id_adicion', 'id_detalle', 'id_adicion')
            ->withPivot('nombre', 'precio_unitario');
    }
}
