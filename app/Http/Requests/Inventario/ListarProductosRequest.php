<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class ListarProductosRequest extends FormRequest
{
    /** Sin los filtros: así, un filtro inválido no redirige una y otra vez. */
    protected $redirectRoute = 'admin.productos.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'sede' => ['nullable', 'bail', 'integer', 'between:1,2147483647'],
            'categoria' => ['nullable', 'bail', 'integer', 'between:1,2147483647'],
            'buscar' => ['nullable', 'string', 'max:80'],
            'disponible' => ['nullable', 'boolean'],
            'solo_alertas' => ['nullable', 'boolean'],
            'page' => ['nullable', 'bail', 'integer', 'between:1,10000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['categoria' => 'categoría', 'solo_alertas' => 'solo alertas', 'page' => 'página'];
    }
}
