<?php

namespace App\Models;

use App\Enums\CanalNotificacion;
use App\Enums\EstadoPedido;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aviso para un usuario. Los de cambio de estado los crean los triggers de PostgreSQL. */
class Notificacion extends Model
{
    protected $table = 'notificacion';

    protected $primaryKey = 'id_notificacion';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'canal' => CanalNotificacion::class,
            'estado' => EstadoPedido::class,
            'leida' => 'boolean',
            'fecha_envio' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /** @return BelongsTo<Pedido, $this> */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido', 'id_pedido');
    }
}
