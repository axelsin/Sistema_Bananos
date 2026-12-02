<?php

namespace App\Http\Controllers;

use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;

/** Indica qué productos de la carta se pueden pedir, sin mostrar el stock exacto. */
class DisponibilidadController extends Controller
{
    public function __construct(private SedeDAO $sedes, private ProductoDAO $productos) {}

    public function show(int $idSede): JsonResponse
    {
        $activa = (bool) $this->sedes->buscar($idSede)?->activa;

        $productos = $activa
            ? $this->productos->menuPorSede($idSede)->flatMap->productos->map(fn (Producto $producto) => [
                'id_producto' => $producto->id_producto,
                'disponible' => $producto->disponible_en_sede,
            ])->values()
            : [];

        return response()
            ->json(['sede_activa' => $activa, 'productos' => $productos], $activa ? 200 : 409)
            ->header('Cache-Control', 'no-store');
    }
}
