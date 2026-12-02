<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class ConsultarSedeRequest extends FormRequest
{
    protected $redirectRoute = 'admin.productos.index';

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['sede' => ['nullable', 'bail', 'integer', 'between:1,2147483647']];
    }
}
