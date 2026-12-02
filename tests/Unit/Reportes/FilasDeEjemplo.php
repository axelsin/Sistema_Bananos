<?php

namespace Tests\Unit\Reportes;

use App\DAO\DTO\ReporteRecaudacion;
use Carbon\CarbonImmutable;

/**
 * Filas como las que devuelve la consulta de ReporteDAO, con estas ventas:
 *
 * - 10/11, Centro, Yape: 16.00 (jugo) + 8.50 (combo) + 5.00 (envío) = 29.50.
 *   Se reembolsa completo el 11/11.
 * - 10/11, Centro: combos de 10.00 (billetera sin especificar) y de 4.10 (transferencia).
 * - 11/11, sin sede, efectivo: 8.00 (jugo).
 */
trait FilasDeEjemplo
{
    /** @return list<object> */
    protected function filas(string $controlCobrado = '51.60', string $nombreCombo = 'Combo'): array
    {
        $fila = fn (string $nivel, string $cobrado, string $reembolsado, array $datos = []) => (object) ($datos + [
            'nivel' => $nivel, 'dia' => null, 'metodo' => null, 'billetera' => null, 'nombre' => null,
            'cobrado' => $cobrado, 'reembolsado' => $reembolsado,
        ]);

        return [
            $fila('sede', '43.60', '29.50', ['nombre' => 'Centro']),
            $fila('producto', '22.60', '8.50', ['nombre' => $nombreCombo]),
            $fila('producto', '24.00', '16.00', ['nombre' => 'Jugo']),
            $fila('sede', '0.00', '0.00', ['nombre' => 'Norte']),
            $fila('sede', '8.00', '0.00'),
            $fila('envio', '5.00', '5.00'),
            $fila('dia', '8.00', '29.50', ['dia' => '2026-11-11']),
            $fila('dia', '43.60', '0.00', ['dia' => '2026-11-10']),
            $fila('metodo', '10.00', '0.00', ['metodo' => 'billetera_digital']),
            $fila('metodo', '29.50', '29.50', ['metodo' => 'billetera_digital', 'billetera' => 'yape']),
            $fila('metodo', '8.00', '0.00', ['metodo' => 'efectivo']),
            $fila('metodo', '4.10', '0.00', ['metodo' => 'transferencia']),
            $fila('control', $controlCobrado, '29.50'),
        ];
    }

    /** @param list<object>|null $filas */
    protected function reporte(?array $filas = null): ReporteRecaudacion
    {
        return ReporteRecaudacion::desdeFilas(
            CarbonImmutable::parse('2026-11-09', 'America/Lima'),
            CarbonImmutable::parse('2026-11-11', 'America/Lima'),
            null,
            $filas ?? $this->filas(),
        );
    }
}
