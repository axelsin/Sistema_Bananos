<?php

namespace App\Http\Requests\Reportes;

use App\DAO\Contracts\SedeDAO;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Fechas (en hora de Lima) y sede del reporte. Sin fechas, usa el día de hoy. */
class FiltroReporteRequest extends FormRequest
{
    private const MAXIMO_DIAS = 31;

    /** Vuelve al reporte sin filtros. Con la URL anterior, un filtro inválido se repetiría sin fin. */
    protected $redirectRoute = 'admin.reportes.index';

    protected function prepareForValidation(): void
    {
        if ($this->isNotFilled('desde') && $this->isNotFilled('hasta')) {
            $hoy = self::hoy()->format('Y-m-d');
            $this->merge(['desde' => $hoy, 'hasta' => $hoy]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'desde' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'hasta' => ['bail', 'required', 'date_format:Y-m-d'],
            'id_sede' => ['bail', 'nullable', 'integer', 'between:1,999999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['id_sede' => 'sede'];
    }

    /** @return list<callable> */
    public function after(SedeDAO $sedes): array
    {
        return [function (Validator $validador) use ($sedes): void {
            if ($validador->errors()->isNotEmpty()) {
                return;
            }

            [$desde, $hasta] = [self::fecha($this->input('desde')), self::fecha($this->input('hasta'))];

            if ($hasta->lt($desde)) {
                $validador->errors()->add('hasta', 'La fecha final no puede ser anterior a la inicial.');
            } elseif ($hasta->gt(self::hoy())) {
                $validador->errors()->add('hasta', 'La fecha final no puede ser posterior a hoy.');
            } elseif ($hasta->gte($desde->addDays(self::MAXIMO_DIAS))) {
                $validador->errors()->add('hasta', 'El reporte puede abarcar como máximo '.self::MAXIMO_DIAS.' días.');
            } elseif ($this->filled('id_sede') && $sedes->buscar((int) $this->input('id_sede')) === null) {
                $validador->errors()->add('id_sede', 'La sede elegida no existe.');
            }
        }];
    }

    public function desde(): CarbonImmutable
    {
        return self::fecha($this->validated('desde'));
    }

    public function hasta(): CarbonImmutable
    {
        return self::fecha($this->validated('hasta'));
    }

    public function idSede(): ?int
    {
        $idSede = $this->validated('id_sede');

        return $idSede === null ? null : (int) $idSede;
    }

    private static function hoy(): CarbonImmutable
    {
        return CarbonImmutable::today('America/Lima');
    }

    private static function fecha(string $fecha): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $fecha, 'America/Lima');
    }
}
