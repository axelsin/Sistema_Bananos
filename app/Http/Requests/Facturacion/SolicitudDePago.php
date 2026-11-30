<?php

namespace App\Http\Requests\Facturacion;

use App\Enums\TipoComprobante;
use App\Http\Requests\Facturacion\Reglas\Ruc;
use App\Http\Requests\Facturacion\Reglas\SinNumeroDeTarjeta;
use App\Models\Pago;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Base de los formularios de pago. */
abstract class SolicitudDePago extends FormRequest
{
    /**
     * Si hay errores, solo estos campos se guardan en la sesión para volver a mostrarlos.
     * Nunca la referencia, el DNI, el RUC ni los textos libres: podrían llevar datos privados.
     */
    private const CAMPOS_QUE_SE_RECUERDAN = ['medio', 'tipo_comprobante'];

    protected function prepareForValidation(): void
    {
        $normalizar = [
            'referencia' => Pago::normalizarReferencia(...),
            'doc_cliente' => fn (string $documento) => preg_replace('/\s+/', '', $documento),
            'razon_social' => Str::squish(...),
            'motivo' => Str::squish(...),
        ];

        foreach ($normalizar as $campo => $funcion) {
            if (is_string($valor = $this->input($campo)) && mb_check_encoding($valor, 'UTF-8')) {
                $this->merge([$campo => $funcion($valor)]);
            }
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        throw new ValidationException($validator, redirect($this->getRedirectUrl())
            ->withErrors($validator, $this->errorBag)
            ->withInput($this->only(self::CAMPOS_QUE_SE_RECUERDAN)));
    }

    /** @return array<string, list<mixed>> */
    protected function reglasDelComprobante(): array
    {
        $esFactura = $this->input('tipo_comprobante') === TipoComprobante::Factura->value;

        return [
            'tipo_comprobante' => ['bail', 'required', Rule::enum(TipoComprobante::class)],
            'doc_cliente' => $esFactura
                ? ['bail', 'required', new Ruc]
                : ['bail', 'nullable', 'string', 'digits:8'],
            'razon_social' => $esFactura
                ? ['bail', 'required', 'string', 'max:150', new SinNumeroDeTarjeta]
                : ['exclude'],
        ];
    }

    /** @return list<mixed> */
    protected function reglasDelIntento(): array
    {
        return ['bail', 'required', 'integer', 'between:0,999999'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'medio' => 'método de pago',
            'referencia' => 'número de operación',
            'tipo_comprobante' => 'tipo de comprobante',
            'doc_cliente' => $this->input('tipo_comprobante') === TipoComprobante::Factura->value ? 'RUC' : 'DNI',
            'confirmacion' => 'confirmación',
            'abono_recibido' => 'abono recibido',
        ];
    }
}
