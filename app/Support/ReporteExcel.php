<?php

namespace App\Support;

use App\DAO\DTO\ReporteRecaudacion;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Descarga el reporte de recaudación en Excel. Los importes son números, nunca fórmulas. */
final class ReporteExcel
{
    /** @param array<string, string> $encabezado Filtros y hora de generación */
    public static function descargar(ReporteRecaudacion $reporte, array $encabezado, string $archivo): Response
    {
        return new Response(self::generar($reporte, $encabezado), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $archivo),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<string, string> $encabezado */
    private static function generar(ReporteRecaudacion $reporte, array $encabezado): string
    {
        $libro = new Spreadsheet;
        $libro->removeSheetByIndex(0);

        $resumen = [['Reporte de recaudación']];
        foreach ($encabezado as $nombre => $valor) {
            $resumen[] = [$nombre, $valor];
        }
        foreach (['Cobrado' => 'cobrado', 'Reembolsado' => 'reembolsado', 'Neto' => 'neto'] as $nombre => $campo) {
            $resumen[] = ["{$nombre} (S/)", $reporte->control[$campo]];
        }
        self::agregarHoja($libro, 'Resumen', $resumen);

        foreach ($reporte->desgloses() as $titulo => $desglose) {
            $filas = [[$desglose['columna'], 'Cobrado (S/)', 'Reembolsado (S/)', 'Neto (S/)']];
            foreach ([...$desglose['filas'], $desglose['subtotal'], $desglose['total']] as $fila) {
                if ($fila !== null) {
                    $filas[] = [$fila['nombre'], $fila['cobrado'], $fila['reembolsado'], $fila['neto']];
                }
            }
            $hoja = self::agregarHoja($libro, $titulo, $filas);
            $hoja->getStyle('A1:D1')->getFont()->setBold(true);
            $hoja->getStyle('A'.count($filas).':D'.count($filas))->getFont()->setBold(true);
            $hoja->freezePane('A2');
        }
        $libro->setActiveSheetIndex(0);

        $salida = fopen('php://temp', 'w+b');
        try {
            (new Xlsx($libro))->setPreCalculateFormulas(false)->save($salida);
            rewind($salida);

            return stream_get_contents($salida);
        } finally {
            fclose($salida);
            $libro->disconnectWorksheets();
        }
    }

    /** @param list<list<string|int>> $filas Los textos son string y los importes, centavos enteros */
    private static function agregarHoja(Spreadsheet $libro, string $titulo, array $filas): Worksheet
    {
        $hoja = $libro->createSheet()->setTitle($titulo);

        foreach ($filas as $fila => $valores) {
            foreach ($valores as $columna => $valor) {
                $celda = [$columna + 1, $fila + 1];

                if (is_int($valor)) {
                    $hoja->setCellValueExplicit($celda, ReporteRecaudacion::decimal($valor), DataType::TYPE_NUMERIC);
                    $hoja->getStyle($celda)->getNumberFormat()->setFormatCode('#,##0.00');
                } else {
                    $hoja->setCellValueExplicit($celda, self::textoSeguro($valor), DataType::TYPE_STRING);
                }
            }
        }
        foreach (['A', 'B', 'C', 'D'] as $columna) {
            $hoja->getColumnDimension($columna)->setWidth($columna === 'A' ? 36 : 22);
        }

        return $hoja;
    }

    /**
     * Agrega un apóstrofo a los textos que otro programa podría leer como fórmula,
     * por ejemplo si el archivo se guarda después como CSV.
     */
    private static function textoSeguro(string $texto): string
    {
        $texto = mb_scrub($texto, 'UTF-8');
        $peligroso = '/\A(?:[\t\n\v\f\r\x{85}\x{2028}\x{2029}]|[\s\p{Z}\p{C}]*[=+\-@＝＋－＠])/u';

        return preg_match($peligroso, $texto) === 1 ? "'{$texto}" : $texto;
    }
}
