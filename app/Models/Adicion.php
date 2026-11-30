<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Extra que se cobra por cada unidad del producto. */
class Adicion extends Model
{
    protected $table = 'adicion';

    protected $primaryKey = 'id_adicion';

    public $timestamps = false;

    protected $fillable = ['nombre', 'precio', 'activa'];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'activa' => 'boolean',
        ];
    }

    /** @return BelongsToMany<DetalleCarrito, $this> */
    public function detallesCarrito(): BelongsToMany
    {
        return $this->belongsToMany(DetalleCarrito::class, 'detalle_carrito_adicion', 'id_adicion', 'id_detalle_carrito', 'id_adicion', 'id_detalle_carrito');
    }

    /** @return BelongsToMany<DetallePedido, $this> */
    public function detallesPedido(): BelongsToMany
    {
        return $this->belongsToMany(DetallePedido::class, 'detalle_pedido_adicion', 'id_adicion', 'id_detalle', 'id_adicion', 'id_detalle')
            ->withPivot('nombre', 'precio_unitario');
    }
}
