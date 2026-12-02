@extends('layouts.personal')

@section('titulo', 'Usuarios')

@section('contenido')
    <h1>Usuarios</h1>

    <div class="acciones">
        <a class="boton" href="{{ route('admin.usuarios.create') }}">Crear cuenta</a>
    </div>

    <form method="GET" action="{{ route('admin.usuarios.index') }}" class="tarjeta">
        <div class="rejilla">
            <div class="campo">
                <label for="texto">Nombre o correo</label>
                <input id="texto" name="texto" type="search" maxlength="100" value="{{ $filtros['texto'] ?? '' }}">
            </div>

            <div class="campo">
                <label for="rol">Rol</label>
                <select id="rol" name="rol">
                    <option value="">Todos</option>
                    @foreach ($roles as $rol)
                        <option value="{{ $rol->value }}" @selected(($filtros['rol'] ?? null) === $rol->value)>{{ $rol->etiqueta() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="campo">
                <label for="id_sede">Sede</label>
                <select id="id_sede" name="id_sede">
                    <option value="">Todas</option>
                    @foreach ($sedes as $sede)
                        <option value="{{ $sede->id_sede }}" @selected((int) ($filtros['id_sede'] ?? 0) === $sede->id_sede)>
                            {{ $sede->nombre }}{{ $sede->activa ? '' : ' (inactiva)' }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="acciones">
            <button type="submit" class="boton">Filtrar</button>
            <a class="boton boton-secundario" href="{{ route('admin.usuarios.index') }}">Quitar filtros</a>
        </div>
    </form>

    <section class="tarjeta" aria-label="Cuentas del personal">
        @if ($usuarios->isEmpty())
            <p>No hay cuentas con esos filtros.</p>
        @else
            <table class="tabla">
                <caption class="solo-lectores">Cuentas del personal</caption>
                <thead>
                    <tr>
                        <th scope="col">Nombre</th>
                        <th scope="col">Correo</th>
                        <th scope="col">Rol</th>
                        <th scope="col">Sede</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($usuarios as $usuario)
                        <tr>
                            <th scope="row">{{ $usuario->nombre }}</th>
                            <td>{{ $usuario->correo }}</td>
                            <td>{{ $usuario->rol->etiqueta() }}</td>
                            <td>{{ $usuario->sede?->nombre ?? ($usuario->rol->requiereSede() ? 'Sin sede' : 'Todas') }}</td>
                            <td>
                                <span @class(['etiqueta', 'etiqueta-exito' => $usuario->activo, 'etiqueta-peligro' => ! $usuario->activo])>
                                    {{ $usuario->activo ? 'Activa' : 'Inactiva' }}
                                </span>
                            </td>
                            <td>
                                <div class="acciones">
                                    <a class="boton boton-secundario" href="{{ route('admin.usuarios.edit', ['idUsuario' => $usuario->id_usuario]) }}">
                                        Editar <span class="solo-lectores">a {{ $usuario->nombre }}</span>
                                    </a>

                                    @if ($usuario->id_usuario === $idActual)
                                        <span>Tu cuenta</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.usuarios.activo', ['idUsuario' => $usuario->id_usuario]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="activo" value="{{ $usuario->activo ? 0 : 1 }}">
                                            <button type="submit" @class(['boton', 'boton-peligro' => $usuario->activo])>
                                                {{ $usuario->activo ? 'Desactivar' : 'Activar' }}
                                                <span class="solo-lectores">a {{ $usuario->nombre }}</span>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    {{ $usuarios->links() }}

    @include('admin.usuarios._permisos')
@endsection
