<?php

namespace Tests\Unit\Facturacion;

use App\Models\Comprobante;
use App\Models\Concerns\ManejaCentavos;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MontosTest extends TestCase
{
    use ManejaCentavos;

    #[DataProvider('desgloses')]
    public function test_separa_el_igv_incluido(string $total, string $base, string $igv): void
    {
        $this->assertSame(['subtotal' => $base, 'igv' => $igv, 'total' => $total], Comprobante::desglosar($total));
    }

    /** @return list<array{string, string, string}> */
    public static function desgloses(): array
    {
        return [
            ['29.00', '24.58', '4.42'],
            ['118.00', '100.00', '18.00'],
            ['0.00', '0.00', '0.00'],
            ['0.01', '0.01', '0.00'],
            ['0.03', '0.03', '0.00'],
            ['0.04', '0.03', '0.01'],
            ['8.50', '7.20', '1.30'],
            ['99999999.99', '84745762.70', '15254237.29'],
            ['-29.00', '-24.58', '-4.42'],
        ];
    }

    public function test_la_base_se_redondea_al_centimo_y_suma_el_total(): void
    {
        for ($total = 0; $total <= 20000; $total++) {
            $montos = Comprobante::desglosar(self::aDecimal($total));
            $base = self::aCentavos($montos['subtotal']);

            $this->assertSame($total, $base + self::aCentavos($montos['igv']));
            // |base - total / 1.18| <= 0.5 céntimos, multiplicado por 118 para usar enteros.
            $this->assertLessThanOrEqual(59, abs($base * 118 - $total * 100));
        }
    }

    public function test_convierte_centimos_sin_perder_precision(): void
    {
        foreach (['0' => 0, '7' => 700, '7.5' => 750, '0.05' => 5, '-0.05' => -5, '-12.30' => -1230, '19.99' => 1999] as $texto => $centavos) {
            $this->assertSame($centavos, self::aCentavos((string) $texto));
        }

        $this->assertSame('-0.05', self::aDecimal(-5));
        $this->assertSame('1234.50', self::aDecimal(123450));
        $this->assertSame('0.30', Comprobante::sumar('0.10', '0.20'));
    }

    #[DataProvider('montosInvalidos')]
    public function test_rechaza_montos_mal_escritos(string $monto): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::aCentavos($monto);
    }

    /** @return list<array{string}> */
    public static function montosInvalidos(): array
    {
        return [[''], ['1,50'], ['1.505'], ['.5'], ['1e3'], [' 1.00'], ["1.00\n"], ['S/ 1']];
    }
}
