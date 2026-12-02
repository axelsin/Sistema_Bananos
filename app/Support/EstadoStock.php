<?php

namespace App\Support;

/** Se calcula al consultar el stock; no se guarda en la base de datos. */
enum EstadoStock: string
{
    case Agotado = 'agotado';
    case Bajo = 'bajo';
    case Normal = 'normal';

    public static function desde(int $stock, int $minimo): self
    {
        return match (true) {
            $stock <= 0 => self::Agotado,
            $stock <= $minimo => self::Bajo,
            default => self::Normal,
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Agotado => 'Agotado',
            self::Bajo => 'Bajo',
            self::Normal => 'Normal',
        };
    }

    /** Clase de public/css/app.css. */
    public function clase(): string
    {
        return match ($this) {
            self::Agotado => 'etiqueta-peligro',
            self::Bajo => 'etiqueta-aviso',
            self::Normal => 'etiqueta-exito',
        };
    }
}
