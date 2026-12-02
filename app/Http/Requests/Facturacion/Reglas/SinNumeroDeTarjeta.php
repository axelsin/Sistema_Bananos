<?php

namespace App\Http\Requests\Facturacion\Reglas;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Rechaza textos con 13 dígitos seguidos o más, aunque tengan espacios, puntos o guiones en medio. */
class SinNumeroDeTarjeta implements ValidationRule
{
    private const PATRON = '/\p{Nd}(?:[\s\p{Z}\p{Pd}\p{Cf}._]{0,3}\p{Nd}){12}/u';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // preg_match devuelve false si el texto no es UTF-8 válido: también se rechaza.
        if (! is_string($value) || preg_match(self::PATRON, $value) !== 0) {
            $fail('Este texto parece incluir un número de tarjeta. Nunca escribas datos de tarjetas.');
        }
    }
}
