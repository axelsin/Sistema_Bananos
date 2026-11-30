@extends('layouts.cliente')

@section('titulo', 'Notificaciones')

@section('contenido')
    <h1>Notificaciones</h1>

    @forelse ($notificaciones as $notificacion)
        <article class="tarjeta">
            <p>
                <span @class(['etiqueta', 'etiqueta-aviso' => ! $notificacion->leida])>{{ $notificacion->leida ? 'Leída' : 'Nueva' }}</span>
                {{ $notificacion->fecha_envio->format('d/m/Y H:i') }}
            </p>
            <p>{{ $notificacion->mensaje }}</p>
            <div class="acciones">
                @if ($notificacion->id_pedido)
                    <a class="boton boton-secundario" href="{{ route('cliente.pedidos.show', ['idPedido' => $notificacion->id_pedido]) }}">Ver pedido #{{ $notificacion->id_pedido }}</a>
                @endif
                @unless ($notificacion->leida)
                    <form method="POST" action="{{ route('cliente.notificaciones.leida', ['idNotificacion' => $notificacion->id_notificacion]) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="boton boton-secundario">Marcar como leída</button>
                    </form>
                @endunless
            </div>
        </article>
    @empty
        <p>No tienes notificaciones.</p>
    @endforelse

    {{ $notificaciones->links() }}
@endsection
