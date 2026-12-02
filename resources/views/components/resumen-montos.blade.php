@props(['subtotal', 'envio' => null])

{{-- Los precios y el envío ya incluyen el IGV: se informa, pero no se suma. --}}
@php
    $montos = \App\Models\Comprobante::desglosar(\App\Models\Comprobante::sumar($subtotal, $envio ?? '0.00'));
@endphp

<dl {{ $attributes->class(['resumen-montos']) }}>
    <div>
        <dt>Productos</dt>
        <dd>S/ {{ $subtotal }}</dd>
    </div>
    <div>
        <dt>Envío</dt>
        <dd>{{ $envio === null ? 'Por definir' : 'S/ '.$envio }}</dd>
    </div>
    <div>
        <dt><strong>{{ $envio === null ? 'Total sin envío' : 'Total' }}</strong></dt>
        <dd><strong>S/ {{ $montos['total'] }}</strong></dd>
    </div>
    <div>
        <dt>IGV incluido en el total</dt>
        <dd>S/ {{ $montos['igv'] }}</dd>
    </div>
</dl>
