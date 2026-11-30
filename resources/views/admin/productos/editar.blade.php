@extends('layouts.personal')

@section('titulo', $producto->nombre)

@section('contenido')
    <h1>{{ $producto->nombre }}</h1>

    <p><a href="{{ route('admin.productos.index', array_filter(['sede' => $sede?->id_sede])) }}">Volver a productos</a></p>

    @include('admin.productos._stock')
@endsection
