<?php

namespace App\Enums;

/** Valores de ejemplo, por confirmar con el equipo. */
enum NivelAzucar: string
{
    case SinAzucar = 'sin_azucar';
    case Poca = 'poca';
    case Normal = 'normal';
    case Extra = 'extra';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SinAzucar => 'Sin azúcar',
            self::Poca => 'Poca azúcar',
            self::Normal => 'Azúcar normal',
            self::Extra => 'Extra azúcar',
        };
    }
}
