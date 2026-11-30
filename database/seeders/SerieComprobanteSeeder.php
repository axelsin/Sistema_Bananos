<?php

namespace Database\Seeders;

use App\Enums\TipoComprobante;
use App\Models\Comprobante;
use App\Models\Sede;
use App\Models\SerieComprobante;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Crea una serie de boletas (DB01...) y una de facturas (DF01...) por sede.
 * La "D" indica que son de demostración, para no confundirlas con series reales.
 */
class SerieComprobanteSeeder extends Seeder
{
    private const PREFIJOS = ['boleta' => 'DB', 'factura' => 'DF'];

    public function run(): void
    {
        $sedes = Sede::orderBy('id_sede')->pluck('id_sede');

        foreach ($sedes as $posicion => $idSede) {
            foreach (TipoComprobante::cases() as $tipo) {
                $registro = SerieComprobante::where('id_sede', $idSede)->where('tipo', $tipo)->first();
                $serie = $registro->serie ?? sprintf('%s%02d', self::PREFIJOS[$tipo->value], $posicion + 1);
                $ultimo = (int) Comprobante::where('tipo', $tipo)->where('serie', $serie)->max('numero');

                if ($registro === null) {
                    $registro = new SerieComprobante;
                    $registro->id_sede = $idSede;
                    $registro->tipo = $tipo;
                    $registro->serie = $serie;
                    $registro->ultimo_numero = $ultimo;
                    $registro->save();
                } elseif ($registro->ultimo_numero < $ultimo) {
                    throw new RuntimeException("La serie {$serie} ya emitió el número {$ultimo}, pero su contador es menor.");
                }
            }
        }
    }
}
