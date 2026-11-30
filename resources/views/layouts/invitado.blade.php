@extends('layouts.base')

@section('clase', 'pagina-invitado')

@section('cabecera')
    <header class="cabecera">
        <a class="marca" href="{{ url('/') }}">{{ config('app.name') }}</a>
    </header>
@endsection
