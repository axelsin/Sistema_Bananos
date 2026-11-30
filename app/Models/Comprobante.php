<?php

namespace App\Models;

use App\Enums\TipoComprobante;
use App\Models\Concerns\ManejaCentavos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Boleta o factura de demostración, sin validez tributaria.
 * "subtotal" es la base sin IGV, a diferencia de pedido.subtotal.
 */
class Comprobante extends Model
{
    use ManejaCentavos;

    /** Debe verse en la pantalla, en cada página del PDF y al inicio del QR. */
    public const AVISO = 'DOCUMENTO ACADÉMICO – SIN VALIDEZ TRIBUTARIA';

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

    /**
     * Separa el IGV (18 %) que ya está incluido en el total. Ejemplo: 29.00 = 24.58 + 4.42.
     * Sumar 59 (la mitad de 118) redondea la base al céntimo más cercano.
     *
     * @return array{subtotal: string, igv: string, total: string}
     */
    public static function desglosar(string $total): array
    {
        $centavos = self::aCentavos($total);
        $base = intdiv(abs($centavos) * 100 + 59, 118) * ($centavos < 0 ? -1 : 1);

        return [
            'subtotal' => self::aDecimal($base),
            'igv' => self::aDecimal($centavos - $base),
            'total' => self::aDecimal($centavos),
        ];
    }

    public static function sumar(string ...$montos): string
    {
        return self::aDecimal(array_sum(array_map(self::aCentavos(...), $montos)));
    }

    /** Lo ven el dueño del pedido y quien puede atender su pago. */
    public static function puedeVerlo(Usuario $usuario, Pedido $pedido): bool
    {
        return $usuario->id_usuario === $pedido->id_usuario || Pago::puedeAtenderlo($usuario, $pedido);
    }

    public function titulo(): string
    {
        return $this->tipo === TipoComprobante::Factura ? 'FACTURA DEMO' : 'BOLETA DEMO';
    }

    /** Por ejemplo, DB01-00000012. */
    public function codigo(): string
    {
        return sprintf('%s-%08d', $this->serie, $this->numero);
    }

    /** No incluye nombres, DNI ni RUC. */
    public function textoQr(): string
    {
        return implode("\n", [
            self::AVISO,
            $this->codigo(),
            $this->fecha_emision->timezone('America/Lima')->format('d/m/Y'),
            "Total: S/ {$this->total}",
        ]);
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
