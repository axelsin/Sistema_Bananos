<?php

namespace App\Http\Controllers\Cliente\Concerns;

use App\Models\Carrito;
use Illuminate\Http\RedirectResponse;

/** La sede elegida solo se guarda en el carrito activo. */
trait ExigeSede
{
    protected function tieneSede(?Carrito $carrito): bool
    {
        return $carrito?->sede?->activa === true;
    }

    /** Envía al selector de sedes sin perder el aviso que hubiera pendiente. */
    protected function pedirSede(?Carrito $carrito): RedirectResponse
    {
        session()->reflash();
        $respuesta = to_route('cliente.sedes.index');

        return $carrito?->sede !== null && ! session()->has('error')
            ? $respuesta->with('error', "La sede {$carrito->sede->nombre} no está atendiendo. Elige otra.")
            : $respuesta;
    }
}
