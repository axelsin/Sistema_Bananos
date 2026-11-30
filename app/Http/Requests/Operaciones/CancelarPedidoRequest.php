<?php

namespace App\Http\Requests\Operaciones;

use Illuminate\Foundation\Http\FormRequest;

/** Cancelación hecha por el personal: el motivo es obligatorio. */
class CancelarPedidoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'max:200']];
    }
}
