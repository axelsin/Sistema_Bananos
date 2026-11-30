@extends('layouts.cliente')

@section('titulo', 'Confirmar pedido')

@section('contenido')
    <h1>Confirma tu pedido</h1>
    <p>Sede: <strong>{{ $sede->nombre }}</strong>. <a href="{{ route('cliente.carrito.index') }}">Volver al carrito</a></p>

    <section class="tarjeta" aria-labelledby="titulo-productos">
        <h2 id="titulo-productos">Productos</h2>
        @foreach ($resumen->lineas as $linea)
            <p>
                {{ $linea['detalle']->cantidad }} x {{ $linea['detalle']->producto->nombre }}:
                <strong>S/ {{ $linea['subtotal'] }}</strong>
            </p>
            @include('cliente.carrito._personalizacion', ['detalle' => $linea['detalle']])
        @endforeach
    </section>

    <form id="formulario-pedido" method="POST" action="{{ route('cliente.checkout.store') }}">
        @csrf
        <input type="hidden" name="id_carrito" value="{{ $carrito->id_carrito }}">
        <input type="hidden" name="id_sede" value="{{ $sede->id_sede }}">

        <fieldset class="campo">
            <legend>Tipo de entrega</legend>
            <p>
                <label>
                    <input type="radio" name="tipo_entrega" value="recojo" required
                        @checked(old('tipo_entrega', 'recojo') === 'recojo')>
                    Recojo en la sede
                </label>
            </p>
            <p>
                <label>
                    <input type="radio" name="tipo_entrega" value="domicilio"
                        @checked(old('tipo_entrega') === 'domicilio')>
                    A domicilio (envío: S/ {{ $sede->tarifa_envio }})
                </label>
            </p>
            <p class="ayuda">A domicilio se paga con Yape o Plin. Efectivo y tarjeta, solo en la sede.</p>
        </fieldset>

        <fieldset class="campo" data-entrega="domicilio">
            <legend>Dirección (solo a domicilio)</legend>
            <p class="ayuda">Elige una dirección guardada o escribe una nueva, pero no las dos.</p>

            @if ($direcciones->isNotEmpty())
                <div class="campo">
                    <label for="id_direccion">Dirección guardada</label>
                    <select id="id_direccion" name="id_direccion">
                        <option value="">Escribir una nueva</option>
                        @foreach ($direcciones as $direccion)
                            <option value="{{ $direccion->id_direccion }}"
                                @selected((string) old('id_direccion') === (string) $direccion->id_direccion)>
                                {{ $direccion->alias }}: {{ $direccion->direccion }}{{ $direccion->distrito ? ', '.$direccion->distrito : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="campo">
                <label for="nueva_direccion">Nueva dirección</label>
                <input id="nueva_direccion" name="nueva_direccion[direccion]" maxlength="150"
                    value="{{ old('nueva_direccion.direccion') }}">
            </div>
            <div class="campo">
                <label for="nuevo_distrito">Distrito (opcional)</label>
                <input id="nuevo_distrito" name="nueva_direccion[distrito]" maxlength="60"
                    value="{{ old('nueva_direccion.distrito') }}">
            </div>
            <div class="campo">
                <label for="nueva_referencia">Referencia (opcional)</label>
                <input id="nueva_referencia" name="nueva_direccion[referencia]" maxlength="150"
                    value="{{ old('nueva_direccion.referencia') }}">
            </div>
        </fieldset>

        <div class="campo">
            <label for="observaciones">Observaciones del pedido (opcional)</label>
            <textarea id="observaciones" name="observaciones" rows="3" maxlength="300">{{ old('observaciones') }}</textarea>
        </div>

        {{-- Sin JavaScript se muestran los dos resúmenes. --}}
        <section class="tarjeta" data-entrega="recojo">
            <h2>Resumen: recojo en la sede</h2>
            <x-resumen-montos :subtotal="$resumen->subtotal" envio="0.00" />
        </section>
        <section class="tarjeta" data-entrega="domicilio">
            <h2>Resumen: a domicilio</h2>
            <x-resumen-montos :subtotal="$resumen->subtotal" :envio="$sede->tarifa_envio" />
        </section>

        <button class="boton" type="submit">Confirmar pedido</button>
    </form>
@endsection

@push('scripts')
    <script>
        // Muestra solo lo que corresponde al tipo de entrega elegido.
        (function () {
            const formulario = document.getElementById('formulario-pedido');

            function actualizar() {
                const elegido = formulario.querySelector('[name="tipo_entrega"]:checked');
                formulario.querySelectorAll('[data-entrega]').forEach(function (bloque) {
                    bloque.hidden = !elegido || bloque.dataset.entrega !== elegido.value;
                });
            }

            formulario.addEventListener('change', actualizar);
            actualizar();
        })();
    </script>
@endpush
