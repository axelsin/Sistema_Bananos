<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;

/** Recibe el valor final. Si alternara el actual, un doble clic desharía el cambio. */
class CambiarActivoRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['activo' => ['required', 'boolean']];
    }

    public function activo(): bool
    {
        return (bool) $this->validated('activo');
    }
}
