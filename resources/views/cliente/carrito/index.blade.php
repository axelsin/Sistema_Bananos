@extends('layouts.cliente')

@section('titulo', 'Carrito')

@section('contenido')
    <h1>Tu carrito</h1>
    <p>Sede: <strong>{{ $sede->nombre }}</strong>. <a href="{{ route('cliente.sedes.index') }}">Cambiar de sede</a></p>

    @if ($resumen->lineas === [])
        <p class="alerta">Tu carrito está vacío.</p>
        <a class="boton" href="{{ route('cliente.menu.index') }}">Ver la carta</a>
    @else
        @foreach ($resumen->lineas as $linea)
            @php($detalle = $linea['detalle'])
            <section class="tarjeta" aria-labelledby="linea-{{ $detalle->id_detalle_carrito }}">
                <h2 id="linea-{{ $detalle->id_detalle_carrito }}">{{ $detalle->producto->nombre }}</h2>

                @include('cliente.carrito._personalizacion', ['detalle' => $detalle])

                @if ($linea['problemas'] !== [])
                    <div class="alerta alerta-error">
                        <p><strong>No disponible así:</strong></p>
                        <ul>
                            @foreach ($linea['problemas'] as $problema)
                                <li>{{ $problema }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <p>Precio por unidad: S/ {{ $linea['precio_unitario'] }}</p>
                <p><strong>Subtotal: S/ {{ $linea['subtotal'] }}</strong></p>

                <div class="acciones">
                    <form class="acciones" method="POST"
                        action="{{ route('cliente.carrito.items.update', ['idDetalle' => $detalle->id_detalle_carrito]) }}">
                        @csrf
                        @method('PUT')
                        <div>
                            <label for="cantidad-{{ $detalle->id_detalle_carrito }}">Cantidad</label>
                            <input id="cantidad-{{ $detalle->id_detalle_carrito }}" name="cantidad" type="number"
                                min="1" max="20" required value="{{ $detalle->cantidad }}">
                        </div>
                        <button class="boton boton-secundario" type="submit"
                            aria-label="Actualizar la cantidad de {{ $detalle->producto->nombre }}">Actualizar</button>
                    </form>

                    <form method="POST"
                        action="{{ route('cliente.carrito.items.destroy', ['idDetalle' => $detalle->id_detalle_carrito]) }}">
                        @csrf
                        @method('DELETE')
                        <button class="boton boton-peligro" type="submit"
                            aria-label="Quitar {{ $detalle->producto->nombre }}">Quitar</button>
                    </form>
                </div>
            </section>
        @endforeach

        <section class="tarjeta" aria-labelledby="titulo-resumen">
            <h2 id="titulo-resumen">Resumen</h2>
            <x-resumen-montos :subtotal="$resumen->subtotal" :envio="null" />
        </section>

        <div class="acciones">
            <a class="boton boton-secundario" href="{{ route('cliente.menu.index') }}">Seguir comprando</a>
            @if ($resumen->puedeConfirmarse())
                <a class="boton" href="{{ route('cliente.checkout.create') }}">Continuar</a>
            @else
                <button class="boton" type="button" disabled aria-describedby="motivo-bloqueo">Continuar</button>
                <p id="motivo-bloqueo">Corrige o quita los productos marcados para continuar.</p>
            @endif
        </div>
    @endif
@endsection
