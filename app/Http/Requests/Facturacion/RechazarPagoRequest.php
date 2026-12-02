<?php

namespace App\Http\Requests\Facturacion;

use App\Http\Requests\Facturacion\Reglas\SinNumeroDeTarjeta;

class RechazarPagoRequest extends SolicitudDePago
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'intento' => $this->reglasDelIntento(),
            'motivo' => ['bail', 'required', 'string', 'between:5,150', new SinNumeroDeTarjeta],
        ];
    }
}
