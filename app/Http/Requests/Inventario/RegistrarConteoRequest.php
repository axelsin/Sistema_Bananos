<?php

namespace App\Http\Requests\Inventario;

class RegistrarConteoRequest extends FormularioStockRequest
{
    protected $errorBag = 'conteo';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'stock_contado' => ['required', 'bail', 'integer', 'between:0,2147483647'],
            'stock_esperado' => ['required', 'bail', 'integer', 'between:0,2147483647'],
        ] + $this->reglasDelCambio();
    }
}
