@extends('layouts.personal')

@section('titulo', 'Cocina')

@section('contenido')
    <h1>Cocina{{ $sede ? ': '.$sede->nombre : '' }}</h1>

    @if ($sedes)
        <form method="GET" action="{{ route('cocina.index') }}" class="tarjeta">
            <div class="campo">
                <label for="id_sede">Sede</label>
                <select id="id_sede" name="id_sede" required>
                    <option value="">Elige una sede</option>
                    @foreach ($sedes as $opcion)
                        <option value="{{ $opcion->id_sede }}" @selected($opcion->id_sede === $sede?->id_sede)>{{ $opcion->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="boton">Ver pedidos</button>
        </form>
    @endif

    @if ($sede)
        <p class="ayuda">Solo se muestran pedidos pagados. La lista se actualiza cada 5 segundos.</p>
        <div id="tablero-cocina">
            @include('cocina._tablero')
        </div>
        @include('gestion._sondeo', [
            'id' => 'tablero-cocina',
            'url' => route('cocina.tablero', $sedes ? ['id_sede' => $sede->id_sede] : []),
            'intervalo' => 5000,
        ])
    @else
        <p>Elige una sede para ver sus pedidos.</p>
    @endif
@endsection
