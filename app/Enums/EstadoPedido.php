<?php

namespace App\Enums;

enum EstadoPedido: string
{
    case PendientePago = 'pendiente_pago';
    case Recibido = 'recibido';
    case Preparacion = 'preparacion';
    case Listo = 'listo';
    case EnCamino = 'en_camino';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PendientePago => 'Pendiente de pago',
            self::Recibido => 'Recibido',
            self::Preparacion => 'En preparación',
            self::Listo => 'Listo',
            self::EnCamino => 'En camino',
            self::Entregado => 'Entregado',
            self::Cancelado => 'Cancelado',
        };
    }

    /**
     * Cambios que permite la aplicación. PostgreSQL también deja cancelar durante la
     * preparación, pero la aplicación no. El rol y la sede se revisan aparte.
     *
     * @return list<self>
     */
    public function siguientes(TipoEntrega $tipo): array
    {
        return match ($this) {
            self::PendientePago => [self::Recibido, self::Cancelado],
            self::Recibido => [self::Preparacion, self::Cancelado],
            self::Preparacion => [self::Listo],
            self::Listo => [$tipo === TipoEntrega::Domicilio ? self::EnCamino : self::Entregado],
            self::EnCamino => [self::Entregado],
            self::Entregado, self::Cancelado => [],
        };
    }

    public function puedePasarA(self $nuevo, TipoEntrega $tipo): bool
    {
        return in_array($nuevo, $this->siguientes($tipo), true);
    }

    public function esFinal(): bool
    {
        return $this === self::Entregado || $this === self::Cancelado;
    }

    /** Solo se devuelve el stock si todavía no empezó la preparación. */
    public function devuelveStockAlCancelar(): bool
    {
        return $this === self::Recibido;
    }
}
