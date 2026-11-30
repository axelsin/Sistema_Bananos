<?php

namespace App\Exceptions\Inventario;

use App\Exceptions\ReglaNegocioException;
use PDOException;

/** Ya existe una categoría, o un producto de la misma categoría, con ese nombre. */
class NombreDuplicadoException extends ReglaNegocioException
{
    private const RESTRICCIONES = [
        'categoria_nombre_key' => 'Ya existe una categoría con ese nombre.',
        'ux_categoria_nombre_ci' => 'Ya existe una categoría con ese nombre.',
        'producto_id_categoria_nombre_key' => 'Ya existe un producto con ese nombre en la categoría.',
        'ux_producto_nombre_ci' => 'Ya existe un producto con ese nombre en la categoría.',
    ];

    /** Se usa después del rollback. Devuelve null si el error no es de uno de estos nombres. */
    public static function desdeRestriccion(PDOException $error): ?self
    {
        if ((string) ($error->errorInfo[0] ?? '') !== '23505') {
            return null;
        }

        // Solo la primera línea: la segunda muestra los valores que escribió el usuario.
        $linea = strtok((string) ($error->errorInfo[2] ?? ''), "\n") ?: '';

        foreach (self::RESTRICCIONES as $restriccion => $mensaje) {
            if (preg_match('/\b'.$restriccion.'\b/', $linea) === 1) {
                return new self($mensaje, 0, $error);
            }
        }

        return null;
    }
}
