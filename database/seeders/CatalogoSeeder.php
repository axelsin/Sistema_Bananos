<?php

namespace Database\Seeders;

use App\Models\Adicion;
use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Categorías y productos del script del equipo. Solo crea lo que falta; nunca cambia
 * lo que ya existe. El stock lo carga aparte InventarioDAO.
 */
class CatalogoSeeder extends Seeder
{
    /** categoría => [descripción, opciones de sus productos, productos: nombre => [descripción, precio]] */
    private const CARTA = [
        'Jugos' => ['Jugos naturales de fruta', ['permite_azucar', 'permite_adiciones'], [
            'Jugo de naranja' => ['Naranja recién exprimida, 500 ml', '6.00'],
            'Jugo surtido' => ['Plátano, papaya, piña y naranja', '8.00'],
        ]],
        'Batidos' => ['Batidos y licuados', ['permite_azucar', 'permite_leche', 'permite_adiciones'], [
            'Batido de fresa' => ['Fresa con leche, 500 ml', '9.00'],
            'Batido de plátano' => ['Plátano con leche y canela', '8.00'],
        ]],
        'Ensaladas' => ['Ensaladas de fruta y mixtas', [], [
            'Ensalada de frutas' => ['Fruta de estación con yogurt y miel', '10.00'],
        ]],
        'Combos' => ['Combinaciones de jugo + complemento', [], [
            'Combo Bananos' => ['Jugo surtido + ensalada de frutas', '15.00'],
        ]],
    ];

    /** Adiciones de ejemplo, por confirmar con el equipo. No se crean en producción. */
    private const ADICIONES = ['Chía' => '1.50', 'Granola' => '2.00', 'Miel' => '1.00'];

    public function run(): void
    {
        $orden = 0;

        foreach (self::CARTA as $nombre => [$descripcion, $opciones, $productos]) {
            $orden++;

            $categoria = $this->porNombre(Categoria::query(), $nombre)->first()
                ?? Categoria::create(compact('nombre', 'descripcion', 'orden'));

            foreach ($productos as $producto => [$detalle, $precio]) {
                $existe = $this->porNombre(Producto::query(), $producto)
                    ->where('id_categoria', $categoria->id_categoria)
                    ->exists();

                if (! $existe) {
                    Producto::create([
                        'id_categoria' => $categoria->id_categoria,
                        'nombre' => $producto,
                        'descripcion' => $detalle,
                        'precio' => $precio,
                    ] + array_fill_keys($opciones, true));
                }
            }
        }

        if (! app()->isProduction()) {
            foreach (self::ADICIONES as $nombre => $precio) {
                Adicion::firstOrCreate(['nombre' => $nombre], ['precio' => $precio]);
            }
        }
    }

    /** La base no acepta nombres que solo cambian en las mayúsculas. */
    private function porNombre(Builder $consulta, string $nombre): Builder
    {
        return $consulta->whereRaw('lower(nombre) = ?', [Str::lower($nombre)]);
    }
}
