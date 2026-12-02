<?php

namespace App\Models;

use App\Enums\Billetera;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cada intento o decisión sobre un pago. Solo se agregan filas, desde PagoDAO. */
class HistorialPago extends Model
{
    protected $table = 'historial_pago';

    protected $primaryKey = 'id_historial_pago';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'estado_anterior' => EstadoPago::class,
            'estado_nuevo' => EstadoPago::class,
            'intento' => 'integer',
            'metodo' => MetodoPago::class,
            'billetera' => Billetera::class,
            'fecha_cambio' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Pago, $this> */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
