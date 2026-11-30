@extends('layouts.personal')

@section('titulo', 'Nuevo producto')

@section('contenido')
    <h1>Nuevo producto</h1>

    <p><a href="{{ route('admin.productos.index') }}">Volver a productos</a></p>

    @if ($categorias->isEmpty())
        <p class="alerta">Primero crea una categoría.</p>
    @else
        <form method="POST" action="{{ route('admin.productos.store') }}" enctype="multipart/form-data" class="tarjeta">
            @csrf
            @include('admin.productos._formulario', ['producto' => null])
            <button class="boton" type="submit">Crear producto</button>
        </form>
    @endif
@endsection
