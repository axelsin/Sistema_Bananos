@extends('layouts.cliente')

@section('titulo', 'Elige tu sede')

@section('contenido')
    <h1>Elige tu sede</h1>
    <p>La carta y la disponibilidad dependen de la sede. Si cambias, tu carrito se conserva.</p>

    <div class="rejilla">
        @forelse ($sedes as $sede)
            <section class="tarjeta">
                <h2>{{ $sede->nombre }}</h2>
                <p>{{ $sede->direccion }}{{ $sede->distrito ? ', '.$sede->distrito : '' }}</p>

                @if ($sede->id_sede === $idSedeActual)
                    <p><span class="etiqueta">Sede actual</span></p>
                    <a class="boton boton-secundario" href="{{ route('cliente.menu.index') }}">Ver la carta</a>
                @else
                    <form method="POST" action="{{ route('cliente.sede.update') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="id_sede" value="{{ $sede->id_sede }}">
                        <button class="boton" type="submit" aria-label="Elegir {{ $sede->nombre }}">Elegir</button>
                    </form>
                @endif
            </section>
        @empty
            <p class="alerta">No hay sedes disponibles en este momento.</p>
        @endforelse
    </div>
@endsection
