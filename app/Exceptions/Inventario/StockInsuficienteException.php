<?php

namespace App\Exceptions\Inventario;

use App\Exceptions\ReglaNegocioException;

/** No alcanza el stock. Incluye todos los productos que faltan, no solo el primero. */
class StockInsuficienteException extends ReglaNegocioException
{
    /** @param  list<array{id_producto:int,nombre:string,solicitado:int,disponible:int,motivo:string}>  $faltantes */
    public function __construct(public readonly array $faltantes)
    {
        $detalle = array_map(
            fn (array $faltante) => "{$faltante['nombre']} (se necesitan {$faltante['solicitado']} y quedan {$faltante['disponible']})",
            $faltantes,
        );

        parent::__construct('No hay stock suficiente: '.implode(', ', $detalle).'.');
    }
}
