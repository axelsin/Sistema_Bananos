<?php

namespace Tests\Unit\Reportes;

use LogicException;
use PHPUnit\Framework\TestCase;

class ReporteRecaudacionTest extends TestCase
{
    use FilasDeEjemplo;

    public function test_los_cuatro_desgloses_suman_el_total_de_control(): void
    {
        $reporte = $this->reporte();

        $this->assertTrue($reporte->cuadra());
        $this->assertSame(['nombre' => 'Total', 'cobrado' => 5160, 'reembolsado' => 2950, 'neto' => 2210], $reporte->control);
        $this->assertCount(4, $reporte->desgloses());
        foreach ($reporte->desgloses() as $desglose) {
            $this->assertSame($reporte->control, $desglose['total']);
        }
    }

    public function test_el_reembolso_se_resta_el_dia_en_que_se_hace(): void
    {
        // El 9 no tiene ventas pero aparece. El 11, el neto es negativo.
        $this->assertSame([
            ['nombre' => '09/11/2026', 'cobrado' => 0, 'reembolsado' => 0, 'neto' => 0],
            ['nombre' => '10/11/2026', 'cobrado' => 4360, 'reembolsado' => 0, 'neto' => 4360],
            ['nombre' => '11/11/2026', 'cobrado' => 800, 'reembolsado' => 2950, 'neto' => -2150],
        ], $this->reporte()->dias);
        $this->assertSame('-21.50', $this->reporte()::decimal(-2150));
    }

    public function test_muestra_las_sedes_en_cero_los_pedidos_sin_sede_y_el_envio(): void
    {
        $reporte = $this->reporte();

        $this->assertSame(['Centro' => 1410, 'Norte' => 0, 'Sin sede' => 800], array_column($reporte->sedes, 'neto', 'nombre'));
        $this->assertSame(['Combo' => 2260, 'Jugo' => 2400, 'Envío' => 500], array_column($reporte->productos, 'cobrado', 'nombre'));
    }

    public function test_el_subtotal_de_yape_y_plin_no_se_suma_dos_veces(): void
    {
        $reporte = $this->reporte();

        $this->assertSame([
            'Efectivo' => 800,
            'Tarjeta' => 0,
            'Yape' => 2950,
            'Plin' => 0,
            'Billetera digital (sin especificar)' => 1000,
            'Transferencia' => 410,
        ], array_column($reporte->metodos, 'cobrado', 'nombre'));
        $this->assertSame(2950, $reporte->yapePlin['cobrado']);
        $this->assertSame(0, $reporte->yapePlin['neto']);
        $this->assertSame(5160, $reporte->desgloses()['Métodos']['total']['cobrado']);
    }

    public function test_detecta_una_diferencia_de_un_centimo(): void
    {
        $this->assertSame(['día', 'sede', 'producto', 'método de pago'], $this->reporte($this->filas('51.61'))->descuadres);
    }

    public function test_indica_que_desglose_no_coincide(): void
    {
        $filas = array_filter($this->filas(), fn ($fila) => $fila->nivel !== 'envio');

        $this->assertSame(['producto'], $this->reporte(array_values($filas))->descuadres);
    }

    public function test_detecta_la_diferencia_aunque_el_neto_sea_igual(): void
    {
        // Suma S/ 1.00 a lo cobrado y a lo reembolsado.
        $filas = $this->filas();
        $filas[5]->cobrado = '6.00';
        $filas[5]->reembolsado = '6.00';

        $this->assertSame(['producto'], $this->reporte($filas)->descuadres);
    }

    public function test_exige_el_total_de_control(): void
    {
        $this->expectException(LogicException::class);
        $this->reporte([]);
    }
}
