{{-- Botones con los cambios de estado que puede hacer el usuario. PedidoDAO los vuelve a comprobar. Recibe $pedido. --}}
@foreach ($pedido->estado->siguientes($pedido->tipo_entrega) as $siguiente)
    @can('cambiarEstado', [$pedido, $siguiente])
        <form method="POST" action="{{ route('pedidos.estado.update', ['idPedido' => $pedido->id_pedido]) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="estado_actual" value="{{ $pedido->estado->value }}">
            <input type="hidden" name="estado_nuevo" value="{{ $siguiente->value }}">
            <button type="submit" class="boton">
                {{ match ($siguiente) {
                    \App\Enums\EstadoPedido::Preparacion => 'Empezar preparación',
                    \App\Enums\EstadoPedido::Listo => 'Marcar como listo',
                    \App\Enums\EstadoPedido::EnCamino => 'Salir a reparto',
                    default => 'Marcar como entregado',
                } }}
                <span class="solo-lectores">(pedido #{{ $pedido->id_pedido }})</span>
            </button>
        </form>
    @endcan
@endforeach
