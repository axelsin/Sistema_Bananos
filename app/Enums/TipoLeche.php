<?php

namespace App\Enums;

/** Valores de ejemplo, por confirmar con el equipo. */
enum TipoLeche: string
{
    case Entera = 'entera';
    case Descremada = 'descremada';
    case Deslactosada = 'deslactosada';
    case Vegetal = 'vegetal';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Entera => 'Entera',
            self::Descremada => 'Descremada',
            self::Deslactosada => 'Deslactosada',
            self::Vegetal => 'Vegetal',
        };
    }
}
