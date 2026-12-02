<?php

namespace App\Http\Requests\Cliente;

use App\Enums\TipoEntrega;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** No consulta el carrito ni la sede: así se puede repetir la confirmación. */
class ConfirmarPedidoRequest extends FormRequest
{
    /** El formulario envía vacíos los campos que no se usan. */
    protected function prepareForValidation(): void
    {
        if (in_array($this->input('id_direccion'), [null, ''], true)) {
            $this->offsetUnset('id_direccion');
        }

        $nueva = $this->input('nueva_direccion');
        $sinDatos = is_array($nueva)
            && array_filter($nueva, fn ($valor) => ! in_array($valor, [null, ''], true)) === [];
        if ($sinDatos || in_array($nueva, [null, ''], true)) {
            $this->offsetUnset('nueva_direccion');
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $soloDomicilio = 'exclude_unless:tipo_entrega,'.TipoEntrega::Domicilio->value;

        return [
            'id_carrito' => ['required', 'integer', 'between:1,999999999'],
            'id_sede' => ['required', 'integer', 'between:1,999999999'],
            'tipo_entrega' => [
                'required', 'string', Rule::in([TipoEntrega::Recojo->value, TipoEntrega::Domicilio->value]),
            ],
            'observaciones' => ['nullable', 'string', 'max:300'],
            'id_direccion' => [
                $soloDomicilio, 'required_without:nueva_direccion', 'prohibits:nueva_direccion',
                'integer', 'between:1,999999999',
            ],
            'nueva_direccion' => [$soloDomicilio, 'array:direccion,distrito,referencia'],
            'nueva_direccion.direccion' => [$soloDomicilio, 'required_with:nueva_direccion', 'string', 'max:150'],
            'nueva_direccion.distrito' => [$soloDomicilio, 'nullable', 'string', 'max:60'],
            'nueva_direccion.referencia' => [$soloDomicilio, 'nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'id_direccion.required_without' => 'Elige una dirección guardada o escribe una nueva.',
            'id_direccion.prohibits' => 'Elige una dirección guardada o escribe una nueva, pero no las dos.',
            'nueva_direccion.direccion.required_with' => 'Escribe la dirección de entrega.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'id_direccion' => 'dirección',
            'nueva_direccion' => 'nueva dirección',
            'nueva_direccion.direccion' => 'dirección',
            'nueva_direccion.distrito' => 'distrito',
            'nueva_direccion.referencia' => 'referencia',
        ];
    }
}
