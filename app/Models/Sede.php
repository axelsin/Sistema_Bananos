<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una de las sedes de la juguería. */
class Sede extends Model
{
    protected $table = 'sede';

    protected $primaryKey = 'id_sede';

    public $timestamps = false;

    protected $fillable = ['nombre', 'direccion', 'distrito', 'telefono', 'activa', 'tarifa_envio'];

    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'tarifa_envio' => 'decimal:2',
        ];
    }

    /** @return HasMany<Usuario, $this> */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'id_sede', 'id_sede');
    }

    /** @return HasMany<Carrito, $this> */
    public function carritos(): HasMany
    {
        return $this->hasMany(Carrito::class, 'id_sede', 'id_sede');
    }

    /** @return HasMany<Pedido, $this> */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'id_sede', 'id_sede');
    }

    /** @return HasMany<Inventario, $this> */
    public function inventarios(): HasMany
    {
        return $this->hasMany(Inventario::class, 'id_sede', 'id_sede');
    }

    /** @return HasMany<SerieComprobante, $this> */
    public function series(): HasMany
    {
        return $this->hasMany(SerieComprobante::class, 'id_sede', 'id_sede');
    }
}
