<?php

namespace App\Http\Requests\Operaciones;

use App\Enums\RolUsuario;
use Illuminate\Foundation\Http\FormRequest;

class TableroCocinaRequest extends FormRequest
{
    protected $redirectRoute = 'cocina.index';

    /**
     * Cocina siempre usa su propia sede, así que se ignora la que envíe.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        if ($this->user()->rol !== RolUsuario::Administrador) {
            return [];
        }

        return ['id_sede' => [
            $this->routeIs('cocina.tablero') ? 'required' : 'nullable',
            'integer',
            'between:1,999999999',
        ]];
    }

    /** Null solo si el administrador todavía no eligió una sede. */
    public function idSede(): ?int
    {
        if ($this->user()->rol !== RolUsuario::Administrador) {
            return $this->user()->id_sede;
        }

        $idSede = $this->validated('id_sede');

        return $idSede === null ? null : (int) $idSede;
    }
}
