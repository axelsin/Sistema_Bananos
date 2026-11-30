@extends('layouts.invitado')

@section('titulo', 'Iniciar sesión')

@section('contenido')
    <section class="tarjeta">
        <h1>Iniciar sesión</h1>

        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <x-campo-texto nombre="correo" etiqueta="Correo" tipo="email" maxlength="120" autocomplete="username" required />
            <x-campo-texto nombre="password" etiqueta="Contraseña" tipo="password" autocomplete="current-password" required />

            <div class="acciones">
                <button type="submit" class="boton">Ingresar</button>
            </div>
        </form>

        <p>¿No tienes cuenta? <a href="{{ route('registro') }}">Regístrate</a></p>
    </section>
@endsection
