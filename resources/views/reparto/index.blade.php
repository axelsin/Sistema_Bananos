@extends('layouts.personal')

@section('titulo', 'Entregas')

@section('contenido')
    <h1>Entregas</h1>
    <p class="ayuda">La lista se actualiza cada 10 segundos.</p>
    <div id="lista-reparto">
        @include('reparto._lista')
    </div>
    @include('gestion._sondeo', [
        'id' => 'lista-reparto',
        'url' => route('reparto.lista'),
        'intervalo' => 10000,
    ])
@endsection
