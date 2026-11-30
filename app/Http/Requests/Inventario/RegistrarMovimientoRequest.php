<?php

namespace App\Http\Requests\Inventario;

use App\Enums\TipoMovimientoInventario;
use Illuminate\Validation\Rule;

class RegistrarMovimientoRequest extends FormularioStockRequest
{
    protected $errorBag = 'movimiento';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoMovimientoInventario::class)->only([
                TipoMovimientoInventario::Reposicion,
                TipoMovimientoInventario::Merma,
            ])],
            'unidades' => ['required', 'bail', 'integer', 'between:1,9999'],
        ] + $this->reglasDelCambio();
    }
}
