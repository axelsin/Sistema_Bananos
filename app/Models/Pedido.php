<?php

namespace App\Models;

use App\Enums\EstadoPedido;
use App\Enums\TipoEntrega;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pedido de un cliente en una sede. PostgreSQL calcula el subtotal y el total,
 * y registra el historial y las notificaciones de cada cambio de estado.
 */
class Pedido extends Model
{
    protected $table = 'pedido';

    protected $primaryKey = 'id_pedido';

    public $timestamps = false;

    protected $fillable = ['id_direccion', 'direccion_entrega', 'tipo_entrega', 'observaciones'];

    protected function casts(): array
    {
        return [
            'estado' => EstadoPedido::class,
            'tipo_entrega' => TipoEntrega::class,
            'subtotal' => 'decimal:2',
            'costo_envio' => 'decimal:2',
            'total' => 'decimal:2',
            'fecha_hora' => 'immutable_datetime',
            'fecha_recibido' => 'immutable_datetime',
            'fecha_listo' => 'immutable_datetime',
            'fecha_entrega' => 'immutable_datetime',
            'fecha_actualizacion' => 'immutable_datetime',
        ];
    }

    /** Revisa el estado y el tipo de entrega. El rol, la sede y el pago se comprueban aparte. */
    public function puedePasarA(EstadoPedido $nuevo): bool
    {
        return $this->estado->puedePasarA($nuevo, $this->tipo_entrega);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /** @return BelongsTo<Sede, $this> */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'id_sede', 'id_sede');
    }

    /** @return BelongsTo<Carrito, $this> */
    public function carrito(): BelongsTo
    {
        return $this->belongsTo(Carrito::class, 'id_carrito', 'id_carrito');
    }

    /** @return BelongsTo<Direccion, $this> */
    public function direccion(): BelongsTo
    {
        return $this->belongsTo(Direccion::class, 'id_direccion', 'id_direccion');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function cocinero(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_cocinero', 'id_usuario');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_repartidor', 'id_usuario');
    }

    /** @return HasMany<DetallePedido, $this> */
    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'id_pedido', 'id_pedido');
    }

    /** @return HasMany<HistorialEstadoPedido, $this> */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstadoPedido::class, 'id_pedido', 'id_pedido');
    }

    /** @return HasMany<Notificacion, $this> */
    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'id_pedido', 'id_pedido');
    }

    /** @return HasMany<MovimientoInventario, $this> */
    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'id_pedido', 'id_pedido');
    }

    /** @return HasOne<Pago, $this> */
    public function pago(): HasOne
    {
        return $this->hasOne(Pago::class, 'id_pedido', 'id_pedido');
    }

    /** @return HasOne<Comprobante, $this> */
    public function comprobante(): HasOne
    {
        return $this->hasOne(Comprobante::class, 'id_pedido', 'id_pedido');
    }
}
