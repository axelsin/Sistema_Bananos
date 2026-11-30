<?php

namespace App\DAO\DTO;

use App\Enums\Billetera;
use App\Enums\MetodoPago;
use App\Models\Concerns\ManejaCentavos;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Recaudación con sus cuatro desgloses. Todos los importes están en centavos.
 *
 * @phpstan-type Fila array{nombre: string, cobrado: int, reembolsado: int, neto: int}
 */
final readonly class ReporteRecaudacion
{
    use ManejaCentavos;

    /**
     * @param  Fila  $control  Total según los pagos, sin pasar por los desgloses
     * @param  list<Fila>  $dias
     * @param  list<Fila>  $sedes
     * @param  list<Fila>  $productos  Incluye la fila "Envío"
     * @param  list<Fila>  $metodos
     * @param  Fila  $yapePlin  Solo informativo: sus importes ya están en $metodos
     * @param  list<string>  $descuadres  Desgloses que no suman el total de control
     */
    private function __construct(
        public CarbonImmutable $desde,
        public CarbonImmutable $hasta,
        public ?int $idSede,
        public array $control,
        public array $dias,
        public array $sedes,
        public array $productos,
        public array $metodos,
        public array $yapePlin,
        public array $descuadres,
    ) {}

    /** @param iterable<object> $filas Filas de la consulta de ReporteDAO, ordenadas por nombre */
    public static function desdeFilas(CarbonImmutable $desde, CarbonImmutable $hasta, ?int $idSede, iterable $filas): self
    {
        $control = null;
        $envio = self::fila('Envío');
        $dias = $sedes = $productos = $metodos = [];

        // Los días y los métodos actuales aparecen siempre, aunque estén en cero.
        for ($dia = $desde; $dia->lte($hasta); $dia = $dia->addDay()) {
            $dias[$dia->format('Y-m-d')] = self::fila($dia->format('d/m/Y'));
        }
        foreach (['efectivo', 'tarjeta', 'yape', 'plin'] as $clave) {
            $metodos[$clave] = self::fila(self::nombreMetodo($clave));
        }

        foreach ($filas as $fila) {
            $importes = [self::aCentavos((string) $fila->cobrado), self::aCentavos((string) $fila->reembolsado)];

            switch ($fila->nivel) {
                case 'control':
                    $control = self::fila('Total', ...$importes);
                    break;
                case 'dia':
                    $dias[$fila->dia] = self::fila(CarbonImmutable::parse($fila->dia)->format('d/m/Y'), ...$importes);
                    break;
                case 'sede':
                    $sedes[] = self::fila($fila->nombre ?? 'Sin sede', ...$importes);
                    break;
                case 'producto':
                    $productos[] = self::fila($fila->nombre, ...$importes);
                    break;
                case 'envio':
                    $envio = self::fila('Envío', ...$importes);
                    break;
                case 'metodo':
                    // Los pagos antiguos de billetera pueden no indicar si fue Yape o Plin.
                    $clave = $fila->billetera ?? $fila->metodo;
                    $metodos[$clave] = self::fila(self::nombreMetodo($clave), ...$importes);
                    break;
                default:
                    throw new LogicException("Nivel de reporte desconocido: {$fila->nivel}");
            }
        }

        if ($control === null) {
            throw new LogicException('Falta el total de control del reporte.');
        }
        $productos[] = $envio;

        $descuadres = [];
        foreach (['día' => $dias, 'sede' => $sedes, 'producto' => $productos, 'método de pago' => $metodos] as $nombre => $desglose) {
            if (self::totalizar($desglose) !== $control) {
                $descuadres[] = $nombre;
            }
        }

        return new self(
            desde: $desde,
            hasta: $hasta,
            idSede: $idSede,
            control: $control,
            dias: array_values($dias),
            sedes: $sedes,
            productos: $productos,
            metodos: array_values($metodos),
            yapePlin: self::totalizar([$metodos['yape'], $metodos['plin']], 'Subtotal Yape/Plin (ya incluido)'),
            descuadres: $descuadres,
        );
    }

    public function cuadra(): bool
    {
        return $this->descuadres === [];
    }

    /**
     * Los cuatro desgloses, en el mismo orden para la pantalla, el Excel y el PDF.
     *
     * @return array<string, array{columna: string, filas: list<Fila>, subtotal: ?Fila, total: Fila}>
     */
    public function desgloses(): array
    {
        $armar = fn (string $columna, array $filas, ?array $subtotal = null) => [
            'columna' => $columna,
            'filas' => $filas,
            'subtotal' => $subtotal,
            'total' => self::totalizar($filas),
        ];

        return [
            'Días' => $armar('Día', $this->dias),
            'Sedes' => $armar('Sede', $this->sedes),
            'Productos' => $armar('Producto', $this->productos),
            'Métodos' => $armar('Método de pago', $this->metodos, $this->yapePlin),
        ];
    }

    /** Pasa de centavos a texto decimal: 1250 -> "12.50". */
    public static function decimal(int $centavos): string
    {
        return self::aDecimal($centavos);
    }

    /**
     * @param  array<Fila>  $filas
     * @return Fila
     */
    private static function totalizar(array $filas, string $nombre = 'Total'): array
    {
        return self::fila(
            $nombre,
            array_sum(array_column($filas, 'cobrado')),
            array_sum(array_column($filas, 'reembolsado')),
        );
    }

    /** @return Fila */
    private static function fila(string $nombre, int $cobrado = 0, int $reembolsado = 0): array
    {
        return [
            'nombre' => $nombre,
            'cobrado' => $cobrado,
            'reembolsado' => $reembolsado,
            'neto' => $cobrado - $reembolsado,
        ];
    }

    private static function nombreMetodo(string $clave): string
    {
        if ($clave === MetodoPago::BilleteraDigital->value) {
            return 'Billetera digital (sin especificar)';
        }

        return Billetera::tryFrom($clave)?->etiqueta() ?? MetodoPago::from($clave)->etiqueta();
    }
}
