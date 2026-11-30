<?php

namespace App\DAO\Contracts;

use App\DAO\DTO\ReporteRecaudacion;
use Carbon\CarbonImmutable;

interface ReporteDAO
{
    /**
     * Dinero cobrado y reembolsado entre dos días de Lima, incluidos ambos.
     * Con $idSede en null, incluye todas las sedes.
     */
    public function recaudacion(CarbonImmutable $desde, CarbonImmutable $hasta, ?int $idSede): ReporteRecaudacion;
}
