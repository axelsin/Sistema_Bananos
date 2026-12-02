<?php

namespace App\Http\Requests\Operaciones;

use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltroGestionRequest extends FormRequest
{
    protected $redirectRoute = 'gestion.pedidos.index';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $reglas = ['estado' => ['nullable', Rule::enum(EstadoPedido::class)]];

        // Caja siempre usa su propia sede, así que se ignora la que envíe.
        return $this->user()->rol === RolUsuario::Administrador
            ? $reglas + ['id_sede' => ['nullable', 'integer', 'between:1,999999999']]
            : $reglas;
    }

    public function estado(): ?EstadoPedido
    {
        return EstadoPedido::tryFrom((string) $this->validated('estado'));
    }

    /** Solo para el administrador. Null si no eligió una sede. */
    public function idSede(): ?int
    {
        $idSede = $this->validated('id_sede');

        return $idSede === null ? null : (int) $idSede;
    }
}
