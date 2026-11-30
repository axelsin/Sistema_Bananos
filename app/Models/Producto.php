<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Producto de la carta. "disponible" vale para todas las sedes;
 * el stock de cada sede está en Inventario. La imagen está en producto_imagen.
 */
class Producto extends Model
{
    protected $table = 'producto';

    protected $primaryKey = 'id_producto';

    public $timestamps = false;

    protected $fillable = [
        'id_categoria',
        'nombre',
        'descripcion',
        'precio',
        'disponible',
        'permite_azucar',
        'permite_leche',
        'permite_adiciones',
    ];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'disponible' => 'boolean',
            'permite_azucar' => 'boolean',
            'permite_leche' => 'boolean',
            'permite_adiciones' => 'boolean',
            'fecha_actualizacion' => 'immutable_datetime',
        ];
    }

    /**
     * Productos que se muestran en la carta. La sede y el stock se revisan aparte.
     *
     * @param  Builder<self>  $consulta
     */
    #[Scope]
    protected function visibleEnMenu(Builder $consulta): void
    {
        $consulta->where('producto.disponible', true)
            ->whereHas('categoria', fn (Builder $categoria) => $categoria->where('categoria.activa', true));
    }

    /** @return BelongsTo<Categoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'id_categoria', 'id_categoria');
    }

    /** @return HasMany<Inventario, $this> */
    public function inventarios(): HasMany
    {
        return $this->hasMany(Inventario::class, 'id_producto', 'id_producto');
    }

    /** @return HasMany<DetalleCarrito, $this> */
    public function detallesCarrito(): HasMany
    {
        return $this->hasMany(DetalleCarrito::class, 'id_producto', 'id_producto');
    }

    /** @return HasMany<DetallePedido, $this> */
    public function detallesPedido(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'id_producto', 'id_producto');
    }
}
