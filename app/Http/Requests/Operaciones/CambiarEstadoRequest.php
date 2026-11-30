<?php

namespace App\Http\Requests\Operaciones;

use App\Enums\EstadoPedido;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** El rol y la sede se revisan en PedidoDAO, con el pedido bloqueado. */
class CambiarEstadoRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'estado_actual' => ['required', Rule::enum(EstadoPedido::class)],
            'estado_nuevo' => ['required', Rule::enum(EstadoPedido::class)->only([
                EstadoPedido::Preparacion,
                EstadoPedido::Listo,
                EstadoPedido::EnCamino,
                EstadoPedido::Entregado,
            ])],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['estado_actual' => 'estado actual', 'estado_nuevo' => 'nuevo estado'];
    }
}
