@extends('layouts.personal')

@section('titulo', 'Categorías')

@section('contenido')
    <h1>Categorías</h1>

    <div class="acciones">
        <a class="boton" href="{{ route('admin.categorias.create') }}">Nueva categoría</a>
    </div>

    <form method="GET" action="{{ route('admin.categorias.index') }}" class="tarjeta">
        <div class="rejilla">
            <div class="campo">
                <label for="buscar">Nombre</label>
                <input id="buscar" name="buscar" type="search" maxlength="60" value="{{ $filtros['buscar'] ?? '' }}">
            </div>
            <div class="campo">
                <label for="activa">Estado</label>
                <select id="activa" name="activa">
                    <option value="">Todas</option>
                    <option value="1" @selected(($filtros['activa'] ?? null) === '1')>Activas</option>
                    <option value="0" @selected(($filtros['activa'] ?? null) === '0')>Inactivas</option>
                </select>
            </div>
        </div>
        <div class="acciones">
            <button class="boton" type="submit">Filtrar</button>
            <a class="boton boton-secundario" href="{{ route('admin.categorias.index') }}">Limpiar</a>
        </div>
    </form>

    <div class="tarjeta">
        @if ($categorias->isEmpty())
            <p>No hay categorías con estos filtros.</p>
        @else
            <table class="tabla">
                <thead>
                    <tr>
                        <th scope="col" class="numero">Orden</th>
                        <th scope="col">Categoría</th>
                        <th scope="col" class="numero">Productos</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categorias as $categoria)
                        <tr>
                            <td class="numero">{{ $categoria->orden }}</td>
                            <th scope="row">
                                {{ $categoria->nombre }}
                                @if ($categoria->descripcion)
                                    <p class="ayuda">{{ $categoria->descripcion }}</p>
                                @endif
                            </th>
                            <td class="numero">
                                <a href="{{ route('admin.productos.index', ['categoria' => $categoria->id_categoria]) }}">{{ $categoria->productos_count }}<span class="solo-lectores"> productos de {{ $categoria->nombre }}</span></a>
                            </td>
                            <td>
                                <span class="etiqueta {{ $categoria->activa ? 'etiqueta-exito' : 'etiqueta-aviso' }}">{{ $categoria->activa ? 'Activa' : 'Inactiva' }}</span>
                            </td>
                            <td>
                                <a href="{{ route('admin.categorias.edit', ['idCategoria' => $categoria->id_categoria]) }}">Editar<span class="solo-lectores"> {{ $categoria->nombre }}</span></a>
                                <form method="POST" action="{{ route('admin.categorias.estado', ['idCategoria' => $categoria->id_categoria]) }}" class="acciones">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="activa" value="{{ $categoria->activa ? '0' : '1' }}">
                                    <button class="boton boton-secundario" type="submit">{{ $categoria->activa ? 'Desactivar' : 'Activar' }}<span class="solo-lectores"> {{ $categoria->nombre }}</span></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
