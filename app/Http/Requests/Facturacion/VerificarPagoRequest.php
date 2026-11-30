<?php

namespace App\Http\Requests\Facturacion;

use App\Http\Requests\Facturacion\Reglas\Referencia;

/** PagoDAO exige la referencia del POS si el pago es con tarjeta. */
class VerificarPagoRequest extends SolicitudDePago
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'intento' => $this->reglasDelIntento(),
            'referencia' => ['bail', 'nullable', new Referencia],
        ];
    }
}
