<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dirección de entrega de un cliente. */
class Direccion extends Model
{
    protected $table = 'direccion';

    protected $primaryKey = 'id_direccion';

    public $timestamps = false;

    protected $fillable = ['alias', 'direccion', 'distrito', 'referencia'];

    protected function casts(): array
    {
        return [
            'principal' => 'boolean',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /** @return HasMany<Pedido, $this> */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'id_direccion', 'id_direccion');
    }
}
