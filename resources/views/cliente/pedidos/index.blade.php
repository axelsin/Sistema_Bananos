@extends('layouts.cliente')

@section('titulo', 'Mis pedidos')

@section('contenido')
    <h1>Mis pedidos</h1>

    @include('gestion._filtro-fechas', ['ruta' => 'cliente.pedidos.index'])

    @forelse ($pedidos as $pedido)
        <article class="tarjeta">
            <h2>Pedido #{{ $pedido->id_pedido }}</h2>
            <p>@include('gestion._estado', ['estado' => $pedido->estado])</p>
            <p>
                {{ $pedido->fecha_hora->format('d/m/Y H:i') }}<br>
                {{ $pedido->sede?->nombre ?? 'Sin sede' }}, {{ $pedido->tipo_entrega->etiqueta() }}<br>
                <strong>Total: S/ {{ $pedido->total }}</strong>
            </p>
            <a class="boton boton-secundario" href="{{ route('cliente.pedidos.show', ['idPedido' => $pedido->id_pedido]) }}">Ver pedido<span class="solo-lectores"> #{{ $pedido->id_pedido }}</span></a>
        </article>
    @empty
        <p>No hay pedidos con estos filtros.</p>
    @endforelse

    {{ $pedidos->links() }}
@endsection
