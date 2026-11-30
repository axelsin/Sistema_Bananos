@extends('layouts.personal')

@section('titulo', $categoria ? 'Editar categoría' : 'Nueva categoría')

@section('contenido')
    @php
        // Si llega una lista en lugar de un texto, no se muestra.
        $valor = fn (string $campo, int|string|null $actual) => is_array(old($campo)) ? '' : old($campo, $actual);
    @endphp

    <h1>{{ $categoria ? 'Editar categoría' : 'Nueva categoría' }}</h1>

    <p><a href="{{ route('admin.categorias.index') }}">Volver a categorías</a></p>

    <form method="POST" class="tarjeta"
          action="{{ $categoria ? route('admin.categorias.update', ['idCategoria' => $categoria->id_categoria]) : route('admin.categorias.store') }}">
        @csrf
        @if ($categoria)
            @method('PUT')
        @endif

        <div class="campo">
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" maxlength="60" required value="{{ $valor('nombre', $categoria?->nombre) }}"
                   @error('nombre') aria-invalid="true" aria-describedby="error-nombre" @enderror>
            @include('admin.productos._error', ['campo' => 'nombre', 'id' => 'nombre'])
        </div>
        <div class="campo">
            <label for="descripcion">Descripción (opcional)</label>
            <textarea id="descripcion" name="descripcion" maxlength="200" rows="3"
                      @error('descripcion') aria-invalid="true" aria-describedby="error-descripcion" @enderror>{{ $valor('descripcion', $categoria?->descripcion) }}</textarea>
            @include('admin.productos._error', ['campo' => 'descripcion', 'id' => 'descripcion'])
        </div>
        <div class="campo">
            <label for="orden">Orden en la carta</label>
            <input id="orden" name="orden" type="number" min="0" max="999" step="1" required
                   value="{{ $valor('orden', $categoria->orden ?? 0) }}"
                   aria-describedby="ayuda-orden @error('orden') error-orden @enderror" @error('orden') aria-invalid="true" @enderror>
            <p class="ayuda" id="ayuda-orden">Primero aparecen los números más bajos. Si se repiten, se ordenan por nombre.</p>
            @include('admin.productos._error', ['campo' => 'orden', 'id' => 'orden'])
        </div>

        <button class="boton" type="submit">{{ $categoria ? 'Guardar cambios' : 'Crear categoría' }}</button>
    </form>
@endsection
