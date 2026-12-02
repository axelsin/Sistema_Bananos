<?php

namespace App\Http\Requests\Facturacion;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltroPagosRequest extends FormRequest
{
    /** Sin filtro se muestran los pedidos por cobrar o revisar. */
    public const ESTADOS = [
        'sin_pago' => 'Sin pago registrado',
        'pendiente' => 'Pago por revisar',
        'verificado' => 'Pagados',
        'rechazado' => 'Rechazados',
        'reembolsado' => 'Reembolsados',
    ];

    /** Volver a la URL anterior repetiría el error sin fin. */
    protected $redirectRoute = 'caja.pagos.index';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            // Solo la usa el administrador. Caja siempre ve su propia sede.
            'id_sede' => ['nullable', 'integer', 'between:1,999999999'],
        ];
    }
}
