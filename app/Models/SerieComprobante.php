<?php

namespace App\Models;

use App\Enums\TipoComprobante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Contador de comprobantes de una sede y un tipo. */
class SerieComprobante extends Model
{
    protected $table = 'serie_comprobante';

    protected $primaryKey = 'id_serie';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'tipo' => TipoComprobante::class,
            'ultimo_numero' => 'integer',
        ];
    }

    /** @return BelongsTo<Sede, $this> */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'id_sede', 'id_sede');
    }
}
