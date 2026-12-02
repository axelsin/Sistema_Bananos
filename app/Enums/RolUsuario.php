<?php

namespace App\Enums;

enum RolUsuario: string
{
    case Cliente = 'cliente';
    case Caja = 'caja';
    case Cocina = 'cocina';
    case Repartidor = 'repartidor';
    case Administrador = 'administrador';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Cliente => 'Cliente',
            self::Caja => 'Caja',
            self::Cocina => 'Cocina',
            self::Repartidor => 'Repartidor',
            self::Administrador => 'Administrador',
        };
    }

    public function esPersonal(): bool
    {
        return $this !== self::Cliente;
    }

    /** Caja, cocina y reparto trabajan en una sede. El administrador ve todas. */
    public function requiereSede(): bool
    {
        return in_array($this, [self::Caja, self::Cocina, self::Repartidor], true);
    }
}
