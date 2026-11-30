<?php

namespace App\Enums;

enum Billetera: string
{
    case Yape = 'yape';
    case Plin = 'plin';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Yape => 'Yape',
            self::Plin => 'Plin',
        };
    }
}
