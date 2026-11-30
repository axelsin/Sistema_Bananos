<?php

namespace App\Enums;

enum EstadoPago: string
{
    case Pendiente = 'pendiente';
    case Verificado = 'verificado';
    case Rechazado = 'rechazado';
    case Reembolsado = 'reembolsado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Verificado => 'Pagado',
            self::Rechazado => 'Rechazado',
            self::Reembolsado => 'Reembolsado',
        };
    }

    /**
     * Un pago pendiente de Yape o Plin también se puede reembolsar, si el dinero llegó
     * pero el pedido no se puede atender. PagoDAO comprueba ese caso.
     */
    public function puedePasarA(self $nuevo): bool
    {
        return in_array($nuevo, match ($this) {
            self::Pendiente => [self::Verificado, self::Rechazado, self::Reembolsado],
            self::Rechazado => [self::Pendiente],
            self::Verificado => [self::Reembolsado],
            self::Reembolsado => [],
        }, true);
    }
}
