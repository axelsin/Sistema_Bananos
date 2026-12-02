<?php

namespace App\Enums;

enum TipoEntrega: string
{
    case Local = 'local';
    case Recojo = 'recojo';
    case Domicilio = 'domicilio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Local => 'En el local',
            self::Recojo => 'Recojo en tienda',
            self::Domicilio => 'A domicilio',
        };
    }
}
