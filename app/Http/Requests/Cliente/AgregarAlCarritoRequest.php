<?php

namespace App\Http\Requests\Cliente;

use App\Enums\NivelAzucar;
use App\Enums\TipoLeche;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** No acepta precios. CarritoDAO revisa qué opciones permite el producto. */
class AgregarAlCarritoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'id_sede' => ['required', 'integer', 'between:1,999999999'],
            'id_producto' => ['required', 'integer', 'between:1,999999999'],
            'cantidad' => ['required', 'integer', 'between:1,20'],
            'nivel_azucar' => ['nullable', 'string', Rule::enum(NivelAzucar::class)],
            'tipo_leche' => ['nullable', 'string', Rule::enum(TipoLeche::class)],
            'adiciones' => ['nullable', 'array', 'max:10'],
            'adiciones.*' => ['required', 'integer', 'between:1,999999999', 'distinct'],
            'observacion' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['adiciones.*' => 'adiciones', 'observacion' => 'observación'];
    }
}
