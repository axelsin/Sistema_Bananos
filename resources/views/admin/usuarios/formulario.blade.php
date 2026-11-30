@extends('layouts.personal')

@section('titulo', $usuario ? 'Editar cuenta' : 'Crear cuenta')

@section('contenido')
    <h1>{{ $usuario ? 'Editar cuenta' : 'Crear cuenta' }}</h1>

    <form method="POST" class="tarjeta"
        action="{{ $usuario ? route('admin.usuarios.update', ['idUsuario' => $usuario->id_usuario]) : route('admin.usuarios.store') }}">
        @csrf
        @if ($usuario)
            @method('PUT')
        @endif

        <x-campo-texto nombre="nombre" etiqueta="Nombre completo" :valor="$usuario?->nombre" maxlength="100" autocomplete="off" required />
        <x-campo-texto nombre="correo" etiqueta="Correo" tipo="email" :valor="$usuario?->correo" maxlength="120" autocomplete="off" required />
        <x-campo-texto nombre="celular" etiqueta="Celular (opcional)" tipo="tel" :valor="$usuario?->telefono"
            ayuda="9 dígitos, empieza con 9." inputmode="numeric" pattern="9[0-9]{8}" maxlength="9" autocomplete="off" />

        @if ($esPropia)
            <p>Rol: <strong>{{ $usuario->rol->etiqueta() }}</strong>. No puedes cambiar tu propio rol.</p>
            <input type="hidden" name="rol" value="{{ $usuario->rol->value }}">
        @else
            <div class="campo">
                <label for="rol">Rol</label>
                <select id="rol" name="rol" required
                    @error('rol') aria-invalid="true" aria-describedby="rol-error" @enderror>
                    <option value="">Elige un rol</option>
                    @foreach ($roles as $rol)
                        <option value="{{ $rol->value }}" @selected(old('rol', $usuario?->rol->value) === $rol->value)>{{ $rol->etiqueta() }}</option>
                    @endforeach
                </select>
                @error('rol')
                    <p class="error-campo" id="rol-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="campo">
                <label for="id_sede">Sede</label>
                <select id="id_sede" name="id_sede" aria-describedby="id_sede-ayuda @error('id_sede') id_sede-error @enderror"
                    @error('id_sede') aria-invalid="true" @enderror>
                    <option value="">Sin sede</option>
                    @foreach ($sedes as $sede)
                        <option value="{{ $sede->id_sede }}" @selected(old('id_sede', $usuario?->id_sede) == $sede->id_sede)>
                            {{ $sede->nombre }}{{ $sede->activa ? '' : ' (inactiva)' }}
                        </option>
                    @endforeach
                </select>
                <p class="ayuda" id="id_sede-ayuda">Obligatoria para caja, cocina y repartidor. El administrador no tiene sede.</p>
                @error('id_sede')
                    <p class="error-campo" id="id_sede-error">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <x-campo-texto nombre="password" :etiqueta="$usuario ? 'Nueva contraseña (opcional)' : 'Contraseña'" tipo="password"
            :ayuda="'Al menos 8 caracteres, con letras y números.'.($usuario ? ' Si la dejas vacía, no cambia.' : '')"
            minlength="8" autocomplete="new-password" :required="$usuario === null" />
        <x-campo-texto nombre="password_confirmation" etiqueta="Repite la contraseña" tipo="password"
            minlength="8" autocomplete="new-password" :required="$usuario === null" />

        <div class="acciones">
            <button type="submit" class="boton">Guardar</button>
            <a class="boton boton-secundario" href="{{ route('admin.usuarios.index') }}">Cancelar</a>
        </div>
    </form>

    @include('admin.usuarios._permisos')
@endsection
