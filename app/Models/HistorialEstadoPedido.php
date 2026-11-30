<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cambio de estado de un pedido. Lo escriben los triggers de PostgreSQL. */
class HistorialEstadoPedido extends Model
{
    protected $table = 'historial_estado_pedido';

    protected $primaryKey = 'id_historial';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'estado_anterior' => EstadoPedido::class,
            'estado_nuevo' => EstadoPedido::class,
            'fecha_cambio' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Pedido, $this> */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido', 'id_pedido');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
