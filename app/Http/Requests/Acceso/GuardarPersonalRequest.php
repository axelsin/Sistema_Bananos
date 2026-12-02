<?php

namespace App\Http\Requests\Acceso;

use App\Enums\RolUsuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Crea (POST) o edita (PUT) una cuenta del personal. La sede activa la comprueba el DAO. */
class GuardarPersonalRequest extends FormRequest
{
    use ReglasDeUsuario;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['bail', 'required', 'string', 'max:100'],
            'correo' => $this->reglasCorreo(),
            'celular' => ['bail', 'nullable', 'string', 'regex:/^9\d{8}$/D'],
            'rol' => ['bail', 'required', 'string', Rule::enum(RolUsuario::class)->except(RolUsuario::Cliente)],
            'id_sede' => ['bail', Rule::requiredIf($this->rolRequiereSede()), 'nullable', 'integer', 'between:1,2147483647'],
            // Al editar, si se deja vacía, la contraseña no cambia.
            'password' => [
                ...($this->isMethod('POST') ? ['required'] : ['required_with:password_confirmation', 'nullable']),
                ...$this->reglasContrasena(),
            ],
        ];
    }

    private function rolRequiereSede(): bool
    {
        $rol = $this->input('rol');

        return is_string($rol) && RolUsuario::tryFrom($rol)?->requiereSede() === true;
    }

    /** @return array<string, string|null> */
    public function datosUsuario(): array
    {
        $validados = $this->validated();
        $datos = [
            'nombre' => $validados['nombre'],
            'correo' => $validados['correo'],
            'telefono' => $validados['celular'] ?? null,
        ];

        if (($validados['password'] ?? null) !== null) {
            $datos['password_hash'] = $validados['password']; // El modelo la cifra.
        }

        return $datos;
    }

    public function rol(): RolUsuario
    {
        return RolUsuario::from($this->validated('rol'));
    }

    public function idSede(): ?int
    {
        $idSede = $this->validated('id_sede');

        return $this->rol()->requiereSede() && $idSede !== null ? (int) $idSede : null;
    }
}
