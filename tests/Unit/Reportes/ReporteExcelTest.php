<?php

namespace Tests\Unit\Reportes;

use App\Support\ReporteExcel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReporteExcelTest extends TestCase
{
    use FilasDeEjemplo;

    public function test_los_importes_son_numeros_y_no_hay_formulas(): void
    {
        $libro = $this->abrir('=1+1', ['Desde' => '09/11/2026', '@Sede' => '=2+2']);

        $this->assertSame(['Resumen', 'Días', 'Sedes', 'Productos', 'Métodos'], $libro->getSheetNames());
        foreach ($libro->getAllSheets() as $hoja) {
            foreach ($hoja->getCoordinates() as $celda) {
                $this->assertContains($hoja->getCell($celda)->getDataType(), [DataType::TYPE_STRING, DataType::TYPE_NUMERIC]);
            }
        }

        $resumen = $libro->getSheetByName('Resumen');
        $this->assertSame(['Desde', '09/11/2026'], [$resumen->getCell('A2')->getValue(), $resumen->getCell('B2')->getValue()]);
        $this->assertSame(["'@Sede", "'=2+2"], [$resumen->getCell('A3')->getValue(), $resumen->getCell('B3')->getValue()]);
        $this->assertSame(DataType::TYPE_NUMERIC, $resumen->getCell('B6')->getDataType());
        $this->assertEquals(22.10, $resumen->getCell('B6')->getValue());

        $dias = $libro->getSheetByName('Días');
        $this->assertSame(DataType::TYPE_NUMERIC, $dias->getCell('D4')->getDataType());
        $this->assertEquals(-21.50, $dias->getCell('D4')->getValue());

        $this->assertSame("'=1+1", $libro->getSheetByName('Productos')->getCell('A2')->getValue());
    }

    #[DataProvider('textos')]
    public function test_protege_los_textos_que_parecen_formulas(string $texto, bool $seProtege): void
    {
        $valor = $this->abrir('Combo', ['Sede' => $texto])->getSheetByName('Resumen')->getCell('B2')->getValue();

        $this->assertSame($seProtege, str_starts_with((string) $valor, "'"));
    }

    /** @return array<string, array{string, bool}> */
    public static function textos(): array
    {
        return [
            'igual' => ['=1+1', true],
            'más' => ['+1', true],
            'menos' => ['-1', true],
            'arroba' => ['@SUM(1)', true],
            'espacios antes' => ['  =1+1', true],
            'espacio duro antes' => ["\u{A0}=1+1", true],
            'carácter de control antes' => ["\x01=1+1", true],
            'carácter invisible antes' => ["\u{200B}=1+1", true],
            'igual de ancho completo' => ['＝1+1', true],
            'más de ancho completo' => ['＋1', true],
            'menos de ancho completo' => ['－1', true],
            'arroba de ancho completo' => ['＠SUM(1)', true],
            'tabulación' => ["\tCentro", true],
            'salto de línea' => ["\nCentro", true],
            'retorno de carro' => ["\rCentro", true],
            'texto normal' => ['Sede Chosica - Centro', false],
        ];
    }

    /** @param array<string, string> $encabezado */
    private function abrir(string $nombreCombo, array $encabezado): Spreadsheet
    {
        $respuesta = ReporteExcel::descargar($this->reporte($this->filas(nombreCombo: $nombreCombo)), $encabezado, 'reporte.xlsx');
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('private'));
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('no-store'));

        $archivo = tempnam(sys_get_temp_dir(), 'reporte');
        try {
            file_put_contents($archivo, $respuesta->getContent());

            return (new Xlsx)->load($archivo);
        } finally {
            unlink($archivo);
        }
    }
}
