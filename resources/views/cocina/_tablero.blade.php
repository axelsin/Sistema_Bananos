{{-- Parte de la pantalla de cocina que se actualiza sola. Sin datos de contacto ni precios. --}}
<div class="rejilla">
    @foreach ([\App\Enums\EstadoPedido::Recibido, \App\Enums\EstadoPedido::Preparacion, \App\Enums\EstadoPedido::Listo] as $estado)
        @php($columna = $pedidos->where('estado', $estado))

        <section aria-labelledby="columna-{{ $estado->value }}">
            <h2 id="columna-{{ $estado->value }}">{{ $estado->etiqueta() }} ({{ $columna->count() }})</h2>

            @forelse ($columna as $pedido)
                <article class="tarjeta">
                    <h3>Pedido #{{ $pedido->id_pedido }}</h3>
                    <p>
                        <span class="etiqueta">{{ $pedido->tipo_entrega->etiqueta() }}</span>
                        @if ($pedido->fecha_recibido)
                            Recibido a las {{ $pedido->fecha_recibido->format('H:i') }}
                        @endif
                    </p>
                    <ul>
                        @foreach ($pedido->detalles as $detalle)
                            <li>@include('gestion._linea')</li>
                        @endforeach
                    </ul>
                    @if ($pedido->observaciones)
                        <p><strong>Nota del pedido:</strong> {{ $pedido->observaciones }}</p>
                    @endif
                    <div class="acciones">@include('gestion._cambiar-estado')</div>
                </article>
            @empty
                <p>No hay pedidos.</p>
            @endforelse
        </section>
    @endforeach
</div>
