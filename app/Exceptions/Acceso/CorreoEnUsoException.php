<?php

namespace App\Exceptions\Acceso;

use App\Exceptions\ReglaNegocioException;
use Throwable;

class CorreoEnUsoException extends ReglaNegocioException
{
    public function __construct(?Throwable $anterior = null)
    {
        parent::__construct('Ese correo ya está registrado.', 0, $anterior);
    }
}
