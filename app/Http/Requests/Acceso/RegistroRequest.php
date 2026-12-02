<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;

/** El rol, la sede y "activo" no tienen reglas: si alguien los envía, se ignoran. */
class RegistroRequest extends FormRequest
{
    use ReglasDeUsuario {
        prepareForValidation as prepararCorreo;
    }

    protected function prepareForValidation(): void
    {
        $this->prepararCorreo();

        if (is_string($this->celular)) {
            $sinPrefijo = preg_replace('/^\s*\+51\s*/', '', $this->celular) ?? $this->celular;
            $this->merge(['celular' => preg_replace('/\s+/', '', $sinPrefijo)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['bail', 'required', 'string', 'max:100'],
            'correo' => $this->reglasCorreo(),
            'celular' => ['bail', 'required', 'string', 'regex:/^9\d{8}$/D'],
            'direccion' => ['bail', 'required', 'string', 'max:150'],
            'distrito' => ['bail', 'required', 'string', 'max:60'],
            'referencia' => ['bail', 'required', 'string', 'max:150'],
            'password' => ['required', ...$this->reglasContrasena()],
        ];
    }

    /** @return array<string, string> */
    public function datosUsuario(): array
    {
        $datos = $this->validated();

        return [
            'nombre' => $datos['nombre'],
            'correo' => $datos['correo'],
            'telefono' => $datos['celular'],
            'password_hash' => $datos['password'], // El modelo la cifra.
        ];
    }

    /** @return array<string, string|null> */
    public function datosDireccion(): array
    {
        $datos = $this->validated();

        return [
            'direccion' => $datos['direccion'],
            'distrito' => $datos['distrito'],
            'referencia' => $datos['referencia'] ?? null,
        ];
    }
}
