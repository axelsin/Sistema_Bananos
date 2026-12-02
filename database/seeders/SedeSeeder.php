<?php

namespace Database\Seeders;

use App\Models\Sede;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Crea las 7 sedes del documento: 5 en Lurigancho-Chosica y 2 en Chaclacayo.
 *
 * Las 5 primeras ya estaban en la base del equipo. Falta una en cada distrito: se crean
 * como "por confirmar" hasta tener sus datos. La tarifa de envío también es de ejemplo,
 * porque ninguna de las dos fuentes la indica.
 */
class SedeSeeder extends Seeder
{
    private const TARIFA_DE_EJEMPLO = '4.00';

    private const PENDIENTE = 'DIRECCIÓN PENDIENTE DE CONFIRMAR';

    /** nombre => [dirección, distrito, teléfono] */
    private const SEDES = [
        'Sede Iquitos Chosica' => ['Pl. de Armas de Chosica 726', 'Lurigancho-Chosica', '01-3601001'],
        'Sede Chiclayo Echenique' => ['Av. Lima Sur 475', 'Lurigancho-Chosica', '01-3601002'],
        'Sede Callao Chosica' => ['Av. Lima Sur 375', 'Lurigancho-Chosica', '01-3601003'],
        'Sede Arica Chosica' => ['Jr. Arica 247', 'Lurigancho-Chosica', '01-3601004'],
        'Sede Chaclacayo Centro' => ['Centro Comercial Chaclacayo (Interior 20)', 'Chaclacayo', '01-3582001'],
        'Sede Lurigancho-Chosica (por confirmar)' => [self::PENDIENTE, 'Lurigancho-Chosica', null],
        'Sede Chaclacayo (por confirmar)' => [self::PENDIENTE, 'Chaclacayo', null],
    ];

    public function run(): void
    {
        $existentes = Sede::pluck('nombre')->all();
        $otras = array_diff($existentes, array_keys(self::SEDES));

        // Sin esta revisión, habría más de 7 sedes si el equipo cambia el nombre de alguna.
        if ($otras !== []) {
            $this->command?->warn('Ya hay otras sedes ('.implode(', ', $otras).'). No se creó ninguna.');

            return;
        }

        $faltantes = array_diff_key(self::SEDES, array_flip($existentes));

        if ($faltantes !== [] && app()->isProduction()) {
            throw new RuntimeException('Faltan datos reales de las sedes. Los de ejemplo no se usan en producción.');
        }

        foreach ($faltantes as $nombre => [$direccion, $distrito, $telefono]) {
            Sede::create([
                'nombre' => $nombre,
                'direccion' => $direccion,
                'distrito' => $distrito,
                'telefono' => $telefono,
                'tarifa_envio' => self::TARIFA_DE_EJEMPLO,
            ]);
        }
    }
}
