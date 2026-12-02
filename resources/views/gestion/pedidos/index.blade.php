@extends('layouts.personal')

@section('titulo', 'Pedidos')

@section('contenido')
    <h1>Pedidos</h1>

    <form method="GET" action="{{ route('gestion.pedidos.index') }}" class="tarjeta">
        <div class="rejilla">
            <div class="campo">
                <label for="estado">Estado</label>
                <select id="estado" name="estado">
                    <option value="">En curso</option>
                    @foreach ($estados as $estado)
                        <option value="{{ $estado->value }}" @selected($estado->value === ($filtros['estado'] ?? null))>{{ $estado->etiqueta() }}</option>
                    @endforeach
                </select>
            </div>
            @if ($sedes)
                <div class="campo">
                    <label for="id_sede">Sede</label>
                    <select id="id_sede" name="id_sede">
                        <option value="">Todas</option>
                        @foreach ($sedes as $sede)
                            <option value="{{ $sede->id_sede }}" @selected($sede->id_sede === (int) ($filtros['id_sede'] ?? 0))>{{ $sede->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
        <button type="submit" class="boton">Filtrar</button>
    </form>

    <p class="ayuda">La lista se actualiza cada 10 segundos.</p>
    <div id="tabla-pedidos">
        @include('gestion.pedidos._tabla')
    </div>
    @include('gestion._sondeo', [
        'id' => 'tabla-pedidos',
        'url' => route('gestion.pedidos.tabla', array_filter($filtros) + ['page' => $pedidos->currentPage()]),
        'intervalo' => 10000,
    ])
@endsection
