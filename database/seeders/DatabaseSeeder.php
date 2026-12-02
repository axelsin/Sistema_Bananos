<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Se puede ejecutar varias veces: no duplica ni cambia lo que ya existe. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SedeSeeder::class,
            CatalogoSeeder::class,
            SerieComprobanteSeeder::class,
        ]);

        // El stock es de ejemplo: en producción, el administrador registra el real.
        if (! app()->isProduction()) {
            $this->call(InventarioSeeder::class);
        }
    }
}
