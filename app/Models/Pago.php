<?php

namespace App\Models;

use App\Enums\Billetera;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoComprobante;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Pago de un pedido. Si se rechaza, se corrige en la misma fila y aumenta "intento".
 * Los datos del comprobante se guardan aquí hasta emitirlo.
 */
class Pago extends Model
{
    public const MENSAJE_REFERENCIA = 'El número de operación debe tener de 4 a 20 letras, números o guiones, y menos de 13 dígitos. Nunca escribas el número de una tarjeta.';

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

    /** Caja atiende los pagos de su sede; el administrador, los de todas. */
    public static function puedeAtenderlo(Usuario $usuario, Pedido $pedido): bool
    {
        return match ($usuario->rol) {
            RolUsuario::Administrador => true,
            RolUsuario::Caja => $usuario->id_sede !== null && $usuario->id_sede === $pedido->id_sede,
            default => false,
        };
    }

    public static function normalizarReferencia(string $referencia): string
    {
        return Str::upper(preg_replace('/\s+/', '', $referencia));
    }

    /** Con 13 dígitos o más podría ser el número de una tarjeta, aunque lleve guiones. */
    public static function referenciaValida(string $referencia): bool
    {
        return preg_match('/\A[A-Z0-9-]{4,20}\z/', $referencia) === 1
            && preg_match_all('/[0-9]/', $referencia) < 13;
    }

    /**
     * Desactivar un producto, una categoría o una sede solo afecta a los pedidos nuevos. Un
     * pedido ya creado se puede pagar si hay stock, y se revisa otra vez al confirmar el pago.
     *
     * @param  list<array{id_producto: int, nombre: string, solicitado: int, disponible: int, motivo: string}>  $faltantes
     * @return list<array{id_producto: int, nombre: string, solicitado: int, disponible: int, motivo: string}>
     */
    public static function soloSinStock(array $faltantes): array
    {
        return array_values(array_filter(
            $faltantes,
            fn (array $faltante) => $faltante['motivo'] === 'stock_insuficiente',
        ));
    }

    /** @param  list<array{nombre: string, solicitado: int, disponible: int}>  $faltantes */
    public static function describirFaltantes(array $faltantes): string
    {
        return implode(', ', array_map(
            fn (array $faltante) => "no alcanza el stock de {$faltante['nombre']} (se necesitan {$faltante['solicitado']} y quedan {$faltante['disponible']})",
            $faltantes,
        ));
    }

    /** Null si es un método antiguo que ya no se acepta. */
    public function medio(): ?MedioPago
    {
        return MedioPago::desde($this->metodo, $this->billetera);
    }

    public function etiquetaMedio(): string
    {
        return $this->medio()?->etiqueta() ?? $this->metodo->etiqueta();
    }

    /**
     * Al cancelar un pedido sin pagar, su pago no cambia de estado. Por eso se muestra la
     * cancelación: "Pendiente" haría pensar que todavía se puede cobrar.
     */
    public static function etiquetaEstado(?self $pago, Pedido $pedido): string
    {
        if ($pedido->estado === EstadoPedido::Cancelado && $pago?->estado !== EstadoPago::Reembolsado) {
            return 'Pedido cancelado';
        }

        return $pago?->estado->etiqueta() ?? 'Sin registrar';
    }

    /** Caja solo confirma o rechaza un pago pendiente de un pedido que aún se puede pagar. */
    public function sePuedeRevisar(Pedido $pedido): bool
    {
        return $this->estado === EstadoPago::Pendiente && $pedido->estado === EstadoPedido::PendientePago;
    }

    /**
     * Un pago confirmado se reembolsa antes de preparar el pedido. Uno pendiente, solo si es
     * de billetera: el dinero pudo llegar aunque el pedido no se pueda atender.
     */
    public function sePuedeReembolsar(Pedido $pedido): bool
    {
        return ($this->estado === EstadoPago::Verificado && $pedido->estado === EstadoPedido::Recibido)
            || ($this->metodo === MetodoPago::BilleteraDigital && $this->sePuedeRevisar($pedido));
    }

    /** Un pago en revisión con Yape o Plin no se cambia: el cliente quizá ya envió el dinero. */
    public function sePuedeCambiar(): bool
    {
        return $this->estado === EstadoPago::Rechazado
            || ($this->estado === EstadoPago::Pendiente && $this->metodo !== MetodoPago::BilleteraDigital);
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
