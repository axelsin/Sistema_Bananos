<?php

namespace App\Http\Requests\Facturacion;

use App\Enums\MedioPago;
use App\Http\Requests\Facturacion\Reglas\Referencia;
use Illuminate\Validation\Rule;

/** Pago que registra el cliente. Nunca se piden datos de una tarjeta. */
class RegistrarPagoRequest extends SolicitudDePago
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'medio' => ['bail', 'required', Rule::enum(MedioPago::class)],
            // Con efectivo o tarjeta se ignora: el cliente paga en caja.
            'referencia' => ['bail', 'exclude_unless:medio,yape,plin', 'required', new Referencia],
            ...$this->reglasDelComprobante(),
        ];
    }
}
