<?php

namespace App\Enums;

enum TipoComprobante: string
{
    case Boleta = 'boleta';
    case Factura = 'factura';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Boleta => 'Boleta',
            self::Factura => 'Factura',
        };
    }
}
