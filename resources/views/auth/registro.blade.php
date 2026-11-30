@extends('layouts.invitado')

@section('titulo', 'Crear cuenta')

@section('contenido')
    <section class="tarjeta">
        <h1>Crear cuenta</h1>

        <form method="POST" action="{{ route('registro.store') }}">
            @csrf
            <x-campo-texto nombre="nombre" etiqueta="Nombre completo" maxlength="100" autocomplete="name" required />
            <x-campo-texto nombre="correo" etiqueta="Correo" tipo="email" maxlength="120" autocomplete="username" required />
            <x-campo-texto nombre="celular" etiqueta="Celular" tipo="tel" ayuda="9 dígitos, empieza con 9."
                inputmode="numeric" pattern="9[0-9]{8}" maxlength="9" autocomplete="tel-national" required />

            <fieldset>
                <legend>Dirección principal</legend>
                <x-campo-texto nombre="direccion" etiqueta="Dirección" maxlength="150" autocomplete="street-address" required />
                <x-campo-texto nombre="distrito" etiqueta="Distrito" maxlength="60" required />
                <x-campo-texto nombre="referencia" etiqueta="Referencia (opcional)" maxlength="150" />
            </fieldset>

            <x-campo-texto nombre="password" etiqueta="Contraseña" tipo="password"
                ayuda="Al menos 8 caracteres, con letras y números." minlength="8" autocomplete="new-password" required />
            <x-campo-texto nombre="password_confirmation" etiqueta="Repite la contraseña" tipo="password"
                minlength="8" autocomplete="new-password" required />

            <div class="acciones">
                <button type="submit" class="boton">Crear cuenta</button>
            </div>
        </form>

        <p>¿Ya tienes cuenta? <a href="{{ route('login') }}">Inicia sesión</a></p>
    </section>
@endsection
