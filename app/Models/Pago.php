<?php

namespace App\Models;

use App\Enums\Billetera;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\TipoComprobante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pago de un pedido. Si se rechaza, se corrige en la misma fila y aumenta "intento".
 * Los datos del comprobante se guardan aquí hasta emitirlo.
 */
class Pago extends Model
{
    protected $table = 'pago';

    protected $primaryKey = 'id_pago';

    public $timestamps = false;

    protected $fillable = [
        'metodo',
        'billetera',
        'referencia',
        'comprobante_url',
        'tipo_comprobante',
        'doc_cliente',
        'razon_social',
    ];

    protected function casts(): array
    {
        return [
            'metodo' => MetodoPago::class,
            'billetera' => Billetera::class,
            'monto' => 'decimal:2',
            'estado' => EstadoPago::class,
            'intento' => 'integer',
            'tipo_comprobante' => TipoComprobante::class,
            'fecha_pago' => 'immutable_datetime',
            'fecha_verificacion' => 'immutable_datetime',
            'fecha_reembolso' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Pedido, $this> */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido', 'id_pedido');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function verificador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_verificador', 'id_usuario');
    }

    /** @return HasMany<HistorialPago, $this> */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialPago::class, 'id_pago', 'id_pago');
    }
}
