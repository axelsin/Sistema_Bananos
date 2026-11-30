<?php

namespace App\Http\Requests\Acceso;

use App\Enums\RolUsuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltrarPersonalRequest extends FormRequest
{
    /** Sin filtros. Volver a la página anterior podría repetir el mismo error. */
    protected $redirectRoute = 'admin.usuarios.index';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'texto' => ['bail', 'nullable', 'string', 'max:100'],
            'rol' => ['bail', 'nullable', 'string', Rule::enum(RolUsuario::class)->except(RolUsuario::Cliente)],
            'id_sede' => ['bail', 'nullable', 'integer', 'between:1,2147483647'],
        ];
    }
}
