{{-- Lo elegido en una línea del carrito. Se usa en C05 y C06. --}}
@if ($detalle->nivel_azucar || $detalle->tipo_leche || $detalle->adiciones->isNotEmpty() || $detalle->observacion)
    <ul>
        @if ($detalle->nivel_azucar)
            <li>{{ $detalle->nivel_azucar->etiqueta() }}</li>
        @endif
        @if ($detalle->tipo_leche)
            <li>Leche: {{ $detalle->tipo_leche->etiqueta() }}</li>
        @endif
        @foreach ($detalle->adiciones->sortBy('nombre') as $adicion)
            <li>{{ $adicion->nombre }} (+ S/ {{ $adicion->precio }})</li>
        @endforeach
        @if ($detalle->observacion)
            <li>Observación: {{ $detalle->observacion }}</li>
        @endif
    </ul>
@endif
