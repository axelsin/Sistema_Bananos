{{-- Datos del comprobante. $sufijo evita repetir ids si hay varios formularios en la página. --}}
@php
    $tipoElegido = old('tipo_comprobante', $pago?->tipo_comprobante->value ?? 'boleta');
@endphp

<fieldset class="campo">
    <legend>Comprobante de demostración</legend>
    @foreach (\App\Enums\TipoComprobante::cases() as $tipo)
        <p>
            <label>
                <input type="radio" name="tipo_comprobante" value="{{ $tipo->value }}" required
                    @checked($tipoElegido === $tipo->value)>
                {{ $tipo->etiqueta() }}
            </label>
        </p>
    @endforeach

    <div class="campo">
        <label for="doc_cliente{{ $sufijo }}">DNI o RUC</label>
        <input type="text" id="doc_cliente{{ $sufijo }}" name="doc_cliente" inputmode="numeric" maxlength="11"
            autocomplete="off" aria-describedby="ayuda-doc{{ $sufijo }}" value="{{ $pago?->doc_cliente }}">
        <p class="ayuda" id="ayuda-doc{{ $sufijo }}">Boleta: DNI de 8 dígitos, opcional. Factura: RUC de 11 dígitos, obligatorio.</p>
    </div>

    <div class="campo">
        <label for="razon_social{{ $sufijo }}">Razón social (solo para factura)</label>
        <input type="text" id="razon_social{{ $sufijo }}" name="razon_social" maxlength="150"
            autocomplete="off" value="{{ $pago?->razon_social }}">
    </div>
</fieldset>
