<?php

namespace App\Http\Requests\Facturacion\Reglas;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** RUC de 11 dígitos con un prefijo válido y el dígito verificador correcto (módulo 11). */
class Ruc implements ValidationRule
{
    private const PESOS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::esValido($value)) {
            $fail('El RUC no es válido. Revisa sus 11 dígitos.');
        }
    }

    public static function esValido(string $ruc): bool
    {
        if (preg_match('/\A(?:10|15|16|17|20)[0-9]{9}\z/', $ruc) !== 1) {
            return false;
        }

        $suma = 0;
        foreach (self::PESOS as $posicion => $peso) {
            $suma += (int) $ruc[$posicion] * $peso;
        }

        return (11 - $suma % 11) % 10 === (int) $ruc[10];
    }
}
