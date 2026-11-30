@extends($plantilla)

@section('titulo', $comprobante->titulo())

@section('contenido')
    <p class="alerta"><strong>{{ $comprobante::AVISO }}</strong></p>

    @if ($comprobante->anulado)
        <p class="alerta alerta-error">
            <strong>ANULADO</strong>
            @if ($comprobante->fecha_anulacion)
                el {{ $comprobante->fecha_anulacion->timezone('America/Lima')->format('d/m/Y H:i') }}
            @endif
        </p>
    @endif

    <article class="tarjeta">
        <h1>{{ $comprobante->titulo() }}</h1>
        @include('comprobantes._documento')
    </article>

    <div class="acciones">
        <a class="boton" href="{{ route('comprobantes.pdf', $comprobante->id_pedido) }}">Descargar PDF</a>
        @if (Route::has('cliente.pedidos.show') && auth()->user()->rol === \App\Enums\RolUsuario::Cliente)
            <a class="boton boton-secundario" href="{{ route('cliente.pedidos.show', $comprobante->id_pedido) }}">Ver mi pedido</a>
        @endif
    </div>
@endsection
