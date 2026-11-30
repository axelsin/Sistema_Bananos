<?php

namespace App\Models\Concerns;

use InvalidArgumentException;

/** Convierte montos entre texto ("29.00") y céntimos enteros (2900), sin usar float. */
trait ManejaCentavos
{
    protected static function aCentavos(string $monto): int
    {
        if (preg_match('/\A(-?)(\d{1,15})(?:\.(\d{1,2}))?\z/', $monto, $partes) !== 1) {
            throw new InvalidArgumentException('El monto debe tener como máximo dos decimales.');
        }

        $centavos = (int) $partes[2] * 100 + (int) str_pad($partes[3] ?? '', 2, '0');

        return $partes[1] === '-' ? -$centavos : $centavos;
    }

    protected static function aDecimal(int $centavos): string
    {
        $valor = abs($centavos);

        return ($centavos < 0 ? '-' : '').sprintf('%d.%02d', intdiv($valor, 100), $valor % 100);
    }
}
