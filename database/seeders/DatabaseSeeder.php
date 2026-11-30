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
    }
}
