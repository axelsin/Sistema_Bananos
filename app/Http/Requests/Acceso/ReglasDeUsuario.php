<?php

namespace App\Http\Requests\Acceso;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** Reglas que comparten el login, el registro y las cuentas del personal. */
trait ReglasDeUsuario
{
    protected function prepareForValidation(): void
    {
        $correo = $this->input('correo');

        // Si llega una lista, se deja igual para que la rechace la regla "string".
        if (is_string($correo)) {
            $this->merge(['correo' => Str::lower(trim($correo))]);
        }
    }

    /** @return list<mixed> */
    protected function reglasCorreo(): array
    {
        // La expresión es la misma del CHECK ck_usuario_correo: "email" acepta más casos.
        return ['bail', 'required', 'string', 'max:120', 'email', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/'];
    }

    /** @return list<mixed> */
    protected function reglasContrasena(): array
    {
        return [
            'bail', 'string', 'confirmed', Password::min(8)->letters()->numbers(),
            function (string $campo, mixed $valor, Closure $fallar): void {
                // bcrypt ignora lo que pasa de 72 bytes (una tilde ocupa 2) y no acepta el byte nulo.
                if (strlen((string) $valor) > 72 || str_contains((string) $valor, "\0")) {
                    $fallar('La contraseña es demasiado larga o tiene caracteres no permitidos.');
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
            'password.required_with' => 'Escribe la contraseña en los dos campos.',
        ];
    }
}
