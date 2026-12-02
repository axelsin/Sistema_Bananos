<?php

namespace App\Http\Requests\Cliente;

use Illuminate\Foundation\Http\FormRequest;

class FiltrarMenuRequest extends FormRequest
{
    /** Si el filtro no es válido, vuelve a la carta completa. */
    protected $redirectRoute = 'cliente.menu.index';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'categoria' => ['nullable', 'integer', 'between:1,999999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['categoria' => 'categoría'];
    }
}
