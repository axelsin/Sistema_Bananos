<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use ReglasDeUsuario;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'correo' => ['bail', 'required', 'string', 'max:120', 'email'],
            'password' => ['bail', 'required', 'string', 'max:255'],
        ];
    }
}
