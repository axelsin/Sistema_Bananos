{{-- Producto de un pedido con su personalización, sin precios. Recibe $detalle. --}}
<strong>{{ $detalle->cantidad }} x {{ $detalle->nombre_producto ?? $detalle->producto->nombre }}</strong>
@if ($detalle->nivel_azucar)
    <br>{{ $detalle->nivel_azucar->etiqueta() }}
@endif
@if ($detalle->tipo_leche)
    <br>Leche: {{ $detalle->tipo_leche->etiqueta() }}
@endif
@if ($detalle->adiciones->isNotEmpty())
    <br>Adiciones: {{ $detalle->adiciones->pluck('pivot.nombre')->join(', ') }}
@endif
@if ($detalle->observacion)
    <br>Nota: {{ $detalle->observacion }}
@endif
