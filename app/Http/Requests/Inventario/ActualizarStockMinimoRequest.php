<?php

namespace App\Http\Requests\Inventario;

class ActualizarStockMinimoRequest extends FormularioStockRequest
{
    protected $errorBag = 'minimo';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['stock_minimo' => ['required', 'bail', 'integer', 'between:0,9999']];
    }
}
