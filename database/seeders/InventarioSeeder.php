<?php

namespace Database\Seeders;

use App\DAO\Contracts\InventarioDAO;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Stock DE EJEMPLO para las demostraciones. No son cantidades reales.
 * Se puede ejecutar varias veces: no cambia el stock de un producto que ya tiene movimientos.
 */
class InventarioSeeder extends Seeder
{
    private const STOCK = 20;

    private const MINIMO = 5;

    private const MOTIVO = 'Stock de ejemplo (no es real)';

    /** Casos para mostrar en la primera sede activa, la misma que usa el personal de DemoSeeder. */
    private const CASOS = [
        'Batido de fresa' => 3,       // stock bajo
        'Ensalada de frutas' => 1,    // última unidad
        'Combo Bananos' => 0,         // agotado
    ];

    public function run(InventarioDAO $inventarios): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('El stock de ejemplo no se carga en producción.');
        }

        $sedes = Sede::orderByDesc('activa')->orderBy('id_sede')->pluck('id_sede');
        $productos = Producto::orderBy('id_producto')->pluck('nombre', 'id_producto');

        foreach ($sedes as $posicion => $idSede) {
            foreach ($productos as $idProducto => $nombre) {
                $stock = $posicion === 0 ? (self::CASOS[$nombre] ?? self::STOCK) : self::STOCK;

                $inventarios->registrarInicial($idSede, $idProducto, $stock, self::MINIMO, self::MOTIVO);
            }
        }
    }
}
