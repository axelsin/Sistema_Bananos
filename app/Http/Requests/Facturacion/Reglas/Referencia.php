<?php

namespace App\Http\Requests\Facturacion\Reglas;

use App\Models\Pago;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Número de operación ya normalizado con Pago::normalizarReferencia(). */
class Referencia implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Pago::referenciaValida($value)) {
            $fail(Pago::MENSAJE_REFERENCIA);
        }
    }
}
