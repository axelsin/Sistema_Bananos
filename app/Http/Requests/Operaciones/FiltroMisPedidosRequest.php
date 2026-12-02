<?php

namespace App\Http\Requests\Operaciones;

class FiltroMisPedidosRequest extends FiltroFechasRequest
{
    protected $redirectRoute = 'cliente.pedidos.index';
}
