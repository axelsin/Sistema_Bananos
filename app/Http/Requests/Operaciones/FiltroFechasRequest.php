<?php

namespace App\Http\Requests\Operaciones;

use App\DAO\DTO\RangoFechas;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtros comunes de los historiales. Cada clase hija indica en $redirectRoute su
 * página sin filtros: volver a la URL anterior repetiría el error sin fin.
 */
abstract class FiltroFechasRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        // El mínimo y el máximo evitan fechas que PostgreSQL no puede leer.
        $fecha = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];

        return [
            'desde' => $fecha,
            'hasta' => [...$fecha, 'after_or_equal:desde'],
            'id_sede' => ['nullable', 'integer', 'between:1,999999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['desde' => '"desde"', 'hasta' => '"hasta"'];
    }

    public function rango(): RangoFechas
    {
        return RangoFechas::entre($this->validated('desde'), $this->validated('hasta'));
    }

    /** Null si no se eligió una sede. */
    public function idSede(): ?int
    {
        $idSede = $this->validated('id_sede');

        return $idSede === null ? null : (int) $idSede;
    }
}
