<?php

namespace App\Http\Requests\Facturacion;

use App\Enums\MedioPago;
use Illuminate\Validation\Rule;

/** Cobro en el local. La referencia del POS se escribe después, al confirmar el pago. */
class RegistrarCobroRequest extends SolicitudDePago
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'intento' => $this->reglasDelIntento(),
            'medio' => ['bail', 'required', Rule::in([MedioPago::Efectivo->value, MedioPago::Tarjeta->value])],
            ...$this->reglasDelComprobante(),
        ];
    }
}
