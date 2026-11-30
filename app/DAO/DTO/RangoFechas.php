<?php

namespace App\DAO\DTO;

use Carbon\CarbonImmutable;

/**
 * Días completos en hora de Lima: incluye "inicio" y termina justo antes de "fin".
 * Los límites llevan la zona horaria (-05:00) para que PostgreSQL no tenga que suponerla.
 * Un límite null deja ese lado abierto.
 */
final readonly class RangoFechas
{
    private const ZONA = 'America/Lima';

    private function __construct(public ?string $inicio, public ?string $fin) {}

    /** Recibe fechas Y-m-d ya validadas. Incluye todo el día "hasta". */
    public static function entre(?string $desde, ?string $hasta): self
    {
        return new self(
            $desde === null ? null : self::dia($desde)->toIso8601String(),
            $hasta === null ? null : self::dia($hasta)->addDay()->toIso8601String(),
        );
    }

    public static function hoy(): self
    {
        $hoy = CarbonImmutable::now(self::ZONA)->toDateString();

        return self::entre($hoy, $hoy);
    }

    private static function dia(string $fecha): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $fecha, self::ZONA);
    }
}
