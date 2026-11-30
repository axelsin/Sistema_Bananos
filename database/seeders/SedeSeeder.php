<?php

namespace Database\Seeders;

use App\Models\Sede;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Crea las 7 sedes: 5 en Lurigancho-Chosica y 2 en Chaclacayo.
 * El documento no da sus nombres, direcciones ni tarifas de envío: estos datos son
 * de ejemplo y hay que reemplazarlos antes de pasar a producción.
 */
class SedeSeeder extends Seeder
{
    private const SEDES_POR_DISTRITO = ['Lurigancho-Chosica' => 5, 'Chaclacayo' => 2];

    private const TARIFA_DE_EJEMPLO = '4.00';

    public function run(): void
    {
        $sedes = [];
        foreach (self::SEDES_POR_DISTRITO as $distrito => $cantidad) {
            for ($numero = 1; $numero <= $cantidad; $numero++) {
                $sedes["Sede {$distrito} {$numero}"] = $distrito;
            }
        }

        $existentes = Sede::pluck('nombre')->all();
        $otras = array_diff($existentes, array_keys($sedes));

        // Sin esta revisión, habría más de 7 sedes si el equipo ya registró las reales.
        if ($otras !== []) {
            $this->command?->warn('Ya hay otras sedes ('.implode(', ', $otras).'). No se crearon las de ejemplo.');

            return;
        }

        $faltantes = array_diff_key($sedes, array_flip($existentes));

        if ($faltantes !== [] && app()->isProduction()) {
            throw new RuntimeException('Faltan los datos reales de las sedes. Los de ejemplo no se usan en producción.');
        }

        foreach ($faltantes as $nombre => $distrito) {
            Sede::create([
                'nombre' => $nombre,
                'direccion' => 'DIRECCIÓN PENDIENTE DE CONFIRMAR',
                'distrito' => $distrito,
                'tarifa_envio' => self::TARIFA_DE_EJEMPLO,
            ]);
        }
    }
}
