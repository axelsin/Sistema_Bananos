<?php

namespace App\Enums;

/**
 * Opciones de pago que ofrece la aplicación. No es un tipo de PostgreSQL:
 * cada una se guarda como método y billetera.
 */
enum MedioPago: string
{
    case Efectivo = 'efectivo';
    case Tarjeta = 'tarjeta';
    case Yape = 'yape';
    case Plin = 'plin';

    /** Devuelve null si es un método antiguo que ya no se acepta. */
    public static function desde(MetodoPago $metodo, ?Billetera $billetera): ?self
    {
        foreach (self::cases() as $medio) {
            if ($medio->metodo() === $metodo && $medio->billetera() === $billetera) {
                return $medio;
            }
        }

        return null;
    }

    /** @return list<self> */
    public static function paraEntrega(TipoEntrega $tipo): array
    {
        return array_values(array_filter(self::cases(), fn (self $medio) => $medio->sirvePara($tipo)));
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo en caja',
            self::Tarjeta => 'Tarjeta en caja',
            self::Yape => 'Yape',
            self::Plin => 'Plin',
        };
    }

    public function metodo(): MetodoPago
    {
        return match ($this) {
            self::Efectivo => MetodoPago::Efectivo,
            self::Tarjeta => MetodoPago::Tarjeta,
            self::Yape, self::Plin => MetodoPago::BilleteraDigital,
        };
    }

    public function billetera(): ?Billetera
    {
        return match ($this) {
            self::Yape => Billetera::Yape,
            self::Plin => Billetera::Plin,
            self::Efectivo, self::Tarjeta => null,
        };
    }

    public function esBilletera(): bool
    {
        return $this->billetera() !== null;
    }

    /** Efectivo y tarjeta se cobran solo en el local, así que no sirven para domicilio. */
    public function sirvePara(TipoEntrega $tipo): bool
    {
        return $this->esBilletera() || $tipo !== TipoEntrega::Domicilio;
    }
}
