@extends('layouts.personal')

@section('titulo', 'Historial de pedidos')

@section('contenido')
    <h1>Historial de pedidos</h1>

    @include('gestion._filtro-fechas', ['ruta' => 'gestion.pedidos.historial'])

    <p>Pedidos encontrados: {{ $pedidos->total() }}</p>

    <div class="tarjeta">
        <table class="tabla">
            <thead>
                <tr>
                    <th scope="col">Pedido</th>
                    <th scope="col">Fecha</th>
                    <th scope="col">Sede</th>
                    <th scope="col">Cliente</th>
                    <th scope="col">Entrega</th>
                    <th scope="col">Estado</th>
                    <th scope="col" class="numero">Total</th>
                    <th scope="col">Detalle</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pedidos as $pedido)
                    <tr>
                        <th scope="row">#{{ $pedido->id_pedido }}</th>
                        <td>{{ $pedido->fecha_hora->format('d/m/Y H:i') }}</td>
                        <td>{{ $pedido->sede?->nombre ?? 'Sin sede' }}</td>
                        <td>{{ $pedido->usuario->nombre }}</td>
                        <td>{{ $pedido->tipo_entrega->etiqueta() }}</td>
                        <td>@include('gestion._estado', ['estado' => $pedido->estado])</td>
                        <td class="numero">S/ {{ $pedido->total }}</td>
                        <td><a href="{{ route('gestion.pedidos.show', ['idPedido' => $pedido->id_pedido]) }}">Ver detalle<span class="solo-lectores"> del pedido #{{ $pedido->id_pedido }}</span></a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">No hay pedidos con estos filtros.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $pedidos->links() }}
@endsection
