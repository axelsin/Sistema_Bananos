<?php

namespace App\Exceptions\Cliente;

use App\Exceptions\ReglaNegocioException;

/** No hay sede, no está atendiendo o cambió en otra pestaña. */
class SedeNoValidaException extends ReglaNegocioException
{
    public static function sinElegir(): self
    {
        return new self('Primero elige una sede.');
    }

    public static function inactiva(): self
    {
        return new self('La sede no está atendiendo. Elige otra.');
    }

    public static function cambiada(): self
    {
        return new self('Cambiaste de sede en otra pestaña. Revisa la carta y el carrito antes de continuar.');
    }
}
