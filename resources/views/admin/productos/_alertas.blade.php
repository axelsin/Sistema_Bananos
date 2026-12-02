{{-- Si cambia, hay que cambiar también actualizarAlertas() en public/js/inventario-admin.js. --}}
<section class="tarjeta" aria-labelledby="titulo-alertas">
    <h2 id="titulo-alertas">Alertas de stock (<span data-total-alertas aria-live="polite">{{ count($alertas) }}</span>)</h2>

    <div data-alertas>
        @forelse (collect($alertas)->groupBy('id_sede') as $alertasDeSede)
            <h3>{{ $alertasDeSede->first()['sede'] }}</h3>
            <ul>
                @foreach ($alertasDeSede as $alerta)
                    @php
                        $estadoAlerta = \App\Support\EstadoStock::desde($alerta['stock'], $alerta['stock_minimo']);
                    @endphp
                    <li>
                        <a href="{{ route('admin.productos.edit', ['idProducto' => $alerta['id_producto'], 'sede' => $alerta['id_sede']]) }}#stock">{{ $alerta['nombre'] }}</a>
                        <span class="etiqueta {{ $estadoAlerta->clase() }}">{{ $estadoAlerta->etiqueta() }}</span>
                        Stock: {{ $alerta['stock'] }}. Mínimo: {{ $alerta['stock_minimo'] }}.
                    </li>
                @endforeach
            </ul>
        @empty
            <p>No hay alertas de stock.</p>
        @endforelse
    </div>
</section>
