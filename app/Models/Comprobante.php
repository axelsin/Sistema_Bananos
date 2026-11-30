<?php

namespace App\Models;

use App\Enums\TipoComprobante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Boleta o factura de demostración, sin validez tributaria.
 * "subtotal" es la base sin IGV, a diferencia de pedido.subtotal.
 */
class Comprobante extends Model
{
    protected $table = 'comprobante';

    protected $primaryKey = 'id_comprobante';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'tipo' => TipoComprobante::class,
            'numero' => 'integer',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
            'anulado' => 'boolean',
            'fecha_emision' => 'immutable_datetime',
            'fecha_anulacion' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Pedido, $this> */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'id_pedido', 'id_pedido');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_anulacion', 'id_usuario');
    }
}
