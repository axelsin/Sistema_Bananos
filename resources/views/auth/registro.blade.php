@extends('layouts.invitado')

@section('titulo', 'Crear cuenta')

@section('contenido')
    <section class="tarjeta">
        <h1>Crear cuenta</h1>

        <form method="POST" action="{{ route('registro.store') }}">
            @csrf
            <x-campo-texto nombre="nombre" etiqueta="Nombre completo" maxlength="100" autocomplete="name" required />
            <x-campo-texto nombre="correo" etiqueta="Correo" tipo="email" maxlength="120"
                autocomplete="username" list="sugerencias-correo" required />
            <datalist id="sugerencias-correo"></datalist>
            <x-campo-texto nombre="celular" etiqueta="Celular" tipo="tel" valor="+51 "
                ayuda="9 dígitos, empieza con 9 (prefijo +51 por defecto)."
                inputmode="numeric" pattern="(\+51\s*)?9[0-9]{8}" maxlength="14" autocomplete="tel-national" required />

            <fieldset>
                <legend>Dirección principal</legend>
                <x-campo-texto nombre="direccion" etiqueta="Dirección" valor="Av. " maxlength="150"
                    autocomplete="street-address" list="sugerencias-direccion" required />
                <datalist id="sugerencias-direccion">
                    <option value="Av. ">
                    <option value="Jr. ">
                    <option value="Calle ">
                    <option value="Psje. ">
                </datalist>
                <x-campo-texto nombre="distrito" etiqueta="Distrito" maxlength="60" required />
                <x-campo-texto nombre="referencia" etiqueta="Referencia" maxlength="150" required />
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

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const correo = document.getElementById('correo');
                const listaCorreo = document.getElementById('sugerencias-correo');
                const celular = document.getElementById('celular');
                const direccion = document.getElementById('direccion');

                if (correo && listaCorreo) {
                    const actualizarSugerenciaCorreo = () => {
                        const valor = correo.value.trim();
                        listaCorreo.innerHTML = '';

                        if (!valor) return;

                        if (!valor.includes('@')) {
                            const opcion = document.createElement('option');
                            opcion.value = `${valor}@gmail.com`;
                            listaCorreo.appendChild(opcion);
                        } else if (valor.endsWith('@')) {
                            const opcion = document.createElement('option');
                            opcion.value = `${valor}gmail.com`;
                            listaCorreo.appendChild(opcion);
                        }
                    };

                    correo.addEventListener('input', actualizarSugerenciaCorreo);
                    correo.addEventListener('blur', () => {
                        const valor = correo.value.trim();
                        if (valor && !valor.includes('@')) {
                            correo.value = `${valor}@gmail.com`;
                        }
                    });
                }

                if (celular) {
                    celular.addEventListener('focus', () => {
                        if (!celular.value.trim()) {
                            celular.value = '+51 ';
                        }
                    });
                }

                if (direccion) {
                    const validarDireccion = () => {
                        const limpio = direccion.value.trim().toLowerCase();
                        if (limpio === 'av.' || limpio === 'av') {
                            direccion.setCustomValidity('Completa la dirección después de Av.');
                        } else {
                            direccion.setCustomValidity('');
                        }
                    };

                    direccion.addEventListener('input', validarDireccion);
                    direccion.addEventListener('blur', validarDireccion);
                }
            });
        </script>
    @endpush
@endsection
