<?php

namespace App\Enums;

enum TipoMovimientoInventario: string
{
    case Inicial = 'inicial';
    case Reposicion = 'reposicion';
    case Merma = 'merma';
    case Ajuste = 'ajuste';
    case Venta = 'venta';
    case Devolucion = 'devolucion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Inicial => 'Stock inicial',
            self::Reposicion => 'Reposición',
            self::Merma => 'Merma',
            self::Ajuste => 'Ajuste por conteo',
            self::Venta => 'Venta',
            self::Devolucion => 'Devolución',
        };
    }
}
