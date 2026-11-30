<?php

namespace App\Exceptions;

use DomainException;
use PDOException;

/**
 * Una operación no cumple una regla del negocio. Su mensaje se puede mostrar al usuario.
 * bootstrap/app.php la convierte en un aviso en pantalla o en una respuesta JSON 409.
 */
class ReglaNegocioException extends DomainException
{
    /** SQLSTATE de RAISE EXCEPTION, que usan los triggers del sistema. */
    private const REGLA_EN_TRIGGER = 'P0001';

    /** Devuelve null si el error no viene de una regla de un trigger. */
    public static function desdeBaseDeDatos(PDOException $error): ?self
    {
        if ((string) ($error->errorInfo[0] ?? $error->getCode()) !== self::REGLA_EN_TRIGGER) {
            return null;
        }

        // Solo la primera línea: las demás muestran código interno de PostgreSQL.
        $linea = strtok((string) ($error->errorInfo[2] ?? ''), "\n") ?: '';
        $mensaje = trim(preg_replace('/^\p{Lu}+:\s+/u', '', $linea));

        return new self($mensaje !== '' ? $mensaje : 'No se pudo completar la operación.', 0, $error);
    }
}
