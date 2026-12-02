<?php

namespace App\Http\Requests\Operaciones;

class FiltroHistorialRequest extends FiltroFechasRequest
{
    protected $redirectRoute = 'gestion.pedidos.historial';
}
