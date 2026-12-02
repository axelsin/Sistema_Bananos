<?php

namespace App\Exceptions\Acceso;

use App\Exceptions\ReglaNegocioException;

class SedeNoDisponibleException extends ReglaNegocioException
{
    public function __construct()
    {
        parent::__construct('Elige una sede activa.');
    }
}
