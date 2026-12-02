{{-- Parte de la pantalla de entregas que se actualiza sola. --}}
<div class="rejilla">
    <section aria-labelledby="por-repartir">
        <h2 id="por-repartir">Por repartir ({{ $porRepartir->count() }})</h2>
        @forelse ($porRepartir as $pedido)
            <article class="tarjeta">
                <h3>Pedido #{{ $pedido->id_pedido }}</h3>
                <p>{{ $pedido->direccion_entrega }}</p>
                <div class="acciones">@include('gestion._cambiar-estado')</div>
            </article>
        @empty
            <p>No hay pedidos por repartir.</p>
        @endforelse
    </section>

    <section aria-labelledby="en-camino">
        <h2 id="en-camino">Mis pedidos en camino ({{ $enCamino->count() }})</h2>
        @forelse ($enCamino as $pedido)
            <article class="tarjeta">
                <h3>Pedido #{{ $pedido->id_pedido }}</h3>
                <p>{{ $pedido->direccion_entrega }}</p>
                <p>
                    Cliente: {{ $pedido->usuario->nombre }}<br>
                    Teléfono: {{ $pedido->usuario->telefono ?? 'No registrado' }}
                </p>
                @if ($pedido->observaciones)
                    <p><strong>Nota del pedido:</strong> {{ $pedido->observaciones }}</p>
                @endif
                <div class="acciones">@include('gestion._cambiar-estado')</div>
            </article>
        @empty
            <p>No llevas ningún pedido.</p>
        @endforelse
    </section>

    <section aria-labelledby="entregados">
        <h2 id="entregados">Entregados hoy ({{ $entregados->count() }})</h2>
        @forelse ($entregados as $pedido)
            <article class="tarjeta">
                <h3>Pedido #{{ $pedido->id_pedido }}</h3>
                <p>{{ $pedido->direccion_entrega }}</p>
                <p>Entregado a las {{ $pedido->fecha_entrega?->format('H:i') }}</p>
            </article>
        @empty
            <p>Todavía no entregaste pedidos hoy.</p>
        @endforelse
    </section>
</div>
