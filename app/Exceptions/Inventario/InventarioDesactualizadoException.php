<?php

namespace App\Exceptions\Inventario;

use App\Exceptions\ReglaNegocioException;

/** El stock cambió después de abrir el formulario del conteo. */
class InventarioDesactualizadoException extends ReglaNegocioException
{
    public function __construct(public readonly int $stockActual)
    {
        parent::__construct("El stock cambió y ahora es {$stockActual}. Vuelve a contar las unidades.");
    }
}
