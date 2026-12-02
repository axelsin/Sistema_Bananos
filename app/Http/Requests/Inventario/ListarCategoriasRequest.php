<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class ListarCategoriasRequest extends FormRequest
{
    /** Sin los filtros: así, un filtro inválido no redirige una y otra vez. */
    protected $redirectRoute = 'admin.categorias.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'buscar' => ['nullable', 'string', 'max:60'],
            'activa' => ['nullable', 'boolean'],
        ];
    }
}
