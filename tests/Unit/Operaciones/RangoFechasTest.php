<?php

namespace Tests\Unit\Operaciones;

use App\DAO\DTO\RangoFechas;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RangoFechasTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_incluye_todo_el_dia_de_lima_y_excluye_el_siguiente(): void
    {
        $rango = RangoFechas::entre('2026-11-30', '2026-11-30');

        $this->assertSame('2026-11-30T00:00:00-05:00', $rango->inicio);
        $this->assertSame('2026-12-01T00:00:00-05:00', $rango->fin);

        $this->assertFalse($this->contiene($rango, '2026-11-29T23:59:59-05:00'));
        $this->assertTrue($this->contiene($rango, '2026-11-30T00:00:00-05:00'));
        $this->assertTrue($this->contiene($rango, '2026-11-30T23:59:59.999999-05:00'));
        $this->assertFalse($this->contiene($rango, '2026-12-01T00:00:00-05:00'));
        // Las 23:59:59 de Lima ya son del día siguiente en UTC.
        $this->assertTrue($this->contiene($rango, '2026-12-01T04:59:59Z'));
    }

    public function test_una_fecha_vacia_deja_abierto_ese_lado(): void
    {
        $this->assertNull(RangoFechas::entre(null, '2026-01-31')->inicio);
        $this->assertSame('2026-02-01T00:00:00-05:00', RangoFechas::entre(null, '2026-01-31')->fin);
        $this->assertNull(RangoFechas::entre('2026-01-31', null)->fin);
    }

    public function test_hoy_es_el_dia_de_lima_y_no_el_de_utc(): void
    {
        CarbonImmutable::setTestNow('2026-12-01T03:00:00Z');

        $this->assertSame('2026-11-30T00:00:00-05:00', RangoFechas::hoy()->inicio);
        $this->assertSame('2026-12-01T00:00:00-05:00', RangoFechas::hoy()->fin);
    }

    private function contiene(RangoFechas $rango, string $fecha): bool
    {
        $momento = new CarbonImmutable($fecha);

        return $momento >= new CarbonImmutable($rango->inicio) && $momento < new CarbonImmutable($rango->fin);
    }
}
