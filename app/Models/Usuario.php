<?php

namespace App\Models;

use App\Enums\RolUsuario;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/** Cliente o miembro del personal. El rol, la sede y "activo" solo los asignan los DAO. */
class Usuario extends Authenticatable
{
    protected $table = 'usuario';

    protected $primaryKey = 'id_usuario';

    public $timestamps = false;

    protected $fillable = ['nombre', 'correo', 'telefono', 'password_hash'];

    protected $hidden = ['password_hash'];

    /** Columna de la contraseña que usa el login de Laravel. */
    protected $authPasswordName = 'password_hash';

    /** La tabla no tiene remember_token: no existe la opción "Recordarme". */
    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'rol' => RolUsuario::class,
            'activo' => 'boolean',
            'fecha_registro' => 'immutable_datetime',
            'fecha_actualizacion' => 'immutable_datetime',
        ];
    }

    /** Guarda el correo sin espacios y en minúsculas. El login debe hacer lo mismo. */
    protected function correo(): Attribute
    {
        return Attribute::make(set: fn (string $valor) => Str::lower(trim($valor)));
    }

    /** @return BelongsTo<Sede, $this> */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'id_sede', 'id_sede');
    }

    /** @return HasMany<Direccion, $this> */
    public function direcciones(): HasMany
    {
        return $this->hasMany(Direccion::class, 'id_usuario', 'id_usuario');
    }

    /** @return HasMany<Carrito, $this> */
    public function carritos(): HasMany
    {
        return $this->hasMany(Carrito::class, 'id_usuario', 'id_usuario');
    }

    /** @return HasOne<Carrito, $this> */
    public function carritoActivo(): HasOne
    {
        return $this->hasOne(Carrito::class, 'id_usuario', 'id_usuario')
            ->where('activo', true);
    }

    /** @return HasMany<Pedido, $this> */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'id_usuario', 'id_usuario');
    }

    /** @return HasMany<Pedido, $this> */
    public function pedidosPreparados(): HasMany
    {
        return $this->hasMany(Pedido::class, 'id_cocinero', 'id_usuario');
    }

    /** @return HasMany<Pedido, $this> */
    public function pedidosRepartidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'id_repartidor', 'id_usuario');
    }

    /** @return HasMany<Pago, $this> */
    public function pagosVerificados(): HasMany
    {
        return $this->hasMany(Pago::class, 'id_verificador', 'id_usuario');
    }

    /** @return HasMany<Notificacion, $this> */
    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'id_usuario', 'id_usuario');
    }

    /** @return HasMany<HistorialEstadoPedido, $this> */
    public function cambiosEstado(): HasMany
    {
        return $this->hasMany(HistorialEstadoPedido::class, 'id_usuario', 'id_usuario');
    }
}
