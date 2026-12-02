<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

/** Base de los formularios de stock de A03. Cada uno tiene su propia bolsa de errores. */
abstract class FormularioStockRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    protected function reglasDelCambio(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:5', 'max:200'],
            'clave_operacion' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'clave_operacion' => 'identificador del formulario',
            'stock_contado' => 'unidades contadas',
            'stock_esperado' => 'stock mostrado',
            'stock_minimo' => 'stock mínimo',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.productos.edit', [
            'idProducto' => $this->route('idProducto'),
            'sede' => $this->route('idSede'),
        ]).'#stock';
    }
}
