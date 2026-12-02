@extends('layouts.personal')

@section('titulo', $producto->nombre)

@section('contenido')
    <h1>{{ $producto->nombre }}</h1>

    <p><a href="{{ route('admin.productos.index', array_filter(['sede' => $sede?->id_sede])) }}">Volver a productos</a></p>

    @unless ($producto->categoria->activa)
        <p class="alerta">La categoría «{{ $producto->categoria->nombre }}» está inactiva, por eso este producto no aparece en la carta.</p>
    @endunless

    <form method="POST" action="{{ route('admin.productos.update', ['idProducto' => $producto->id_producto]) }}" enctype="multipart/form-data" class="tarjeta">
        @csrf
        @method('PUT')
        @include('admin.productos._formulario')
        <button class="boton" type="submit">Guardar cambios</button>
    </form>

    @include('admin.productos._stock')
@endsection
