<?php

namespace App\Http\Requests\Facturacion;

use App\Http\Requests\Facturacion\Reglas\Referencia;
use App\Http\Requests\Facturacion\Reglas\SinNumeroDeTarjeta;

/** PagoDAO decide si hacen falta la referencia de la devolución y "abono_recibido". */
class ReembolsarPagoRequest extends SolicitudDePago
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'intento' => $this->reglasDelIntento(),
            'motivo' => ['bail', 'required', 'string', 'between:5,150', new SinNumeroDeTarjeta],
            'referencia' => ['bail', 'nullable', new Referencia],
            'abono_recibido' => ['nullable', 'boolean'],
            'confirmacion' => ['accepted'],
        ];
    }
}
