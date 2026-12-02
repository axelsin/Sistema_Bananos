<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Unidades de un producto que puede vender una sede. Solo InventarioDAO las modifica. */
class Inventario extends Model
{
    protected $table = 'inventario';

    protected $primaryKey = 'id_inventario';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'stock' => 'integer',
            'stock_minimo' => 'integer',
            'fecha_actualizacion' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Sede, $this> */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'id_sede', 'id_sede');
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }

    /** @return HasMany<MovimientoInventario, $this> */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'id_inventario', 'id_inventario');
    }
}
