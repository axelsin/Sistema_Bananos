<?php

namespace App\Http\Requests\Operaciones;

use Illuminate\Foundation\Http\FormRequest;

/** Cancelación hecha por el cliente: el motivo es opcional. */
class CancelarMiPedidoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['motivo' => ['nullable', 'string', 'max:200']];
    }
}
