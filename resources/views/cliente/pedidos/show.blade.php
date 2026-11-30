@extends('layouts.cliente')

@section('titulo', 'Pedido #'.$pedido->id_pedido)

@section('contenido')
    <h1>Pedido #{{ $pedido->id_pedido }}</h1>

    @if ($pedido->estado === \App\Enums\EstadoPedido::PendientePago)
        <div class="alerta" role="status">
            <p>
                <strong>Pendiente de pago.</strong>
                @if ($pagoEnRevision)
                    Estamos revisando tu pago. Empezaremos a preparar tu pedido cuando se apruebe.
                @elseif ($pedido->pago?->estado === \App\Enums\EstadoPago::Rechazado)
                    Tu pago fue rechazado{{ $pedido->pago->motivo_rechazo ? ': '.$pedido->pago->motivo_rechazo : '' }}. Revisa los datos y regístralo otra vez.
                @elseif ($pedido->pago)
                    Paga en el local para que empecemos a preparar tu pedido.
                @else
                    Registra tu pago para que empecemos a preparar tu pedido.
                @endif
            </p>
            @if (Route::has('pagos.mostrar'))
                <a class="boton" href="{{ route('pagos.mostrar', ['idPedido' => $pedido->id_pedido]) }}">Ver pago</a>
            @endif
        </div>
    @elseif ($pedido->estado === \App\Enums\EstadoPedido::Cancelado)
        <div class="alerta alerta-error" role="status">
            <p><strong>Este pedido fue cancelado.</strong></p>
            @if ($pedido->motivo_cancelacion)
                <p>Motivo: {{ $pedido->motivo_cancelacion }}</p>
            @endif
            @if ($pedido->pago?->estado === \App\Enums\EstadoPago::Reembolsado)
                <p>Se registró el reembolso de tu pago.</p>
            @endif
        </div>
    @endif

    <section class="tarjeta">
        <h2>Seguimiento</h2>
        <ol>
            @foreach ($pasos as $paso)
                <li @if ($paso->actual) aria-current="step" @endif>
                    <strong>{{ $paso->estado->etiqueta() }}</strong>: {{ $paso->situacion() }}
                    @if ($paso->fecha)
                        <br>{{ $paso->fecha->format('d/m/Y H:i') }}
                    @endif
                </li>
            @endforeach
        </ol>
        @unless ($pedido->estado->esFinal())
            <p class="ayuda">Esta página se actualiza sola cuando cambia el pedido.</p>
        @endunless
    </section>

    <section class="tarjeta">
        <h2>Detalle</h2>
        <p>
            {{ $pedido->sede?->nombre ?? 'Sin sede' }}<br>
            {{ $pedido->tipo_entrega->etiqueta() }}{{ $pedido->direccion_entrega ? ': '.$pedido->direccion_entrega : '' }}<br>
            {{ $pedido->fecha_hora->format('d/m/Y H:i') }}
        </p>
        <ul>
            @foreach ($pedido->detalles as $detalle)
                <li>@include('gestion._linea')<br>S/ {{ $detalle->subtotal }}</li>
            @endforeach
        </ul>
        @if ($pedido->observaciones)
            <p><strong>Nota del pedido:</strong> {{ $pedido->observaciones }}</p>
        @endif
        <x-resumen-montos :subtotal="$pedido->subtotal" :envio="$pedido->costo_envio" />
        @if ($pedido->comprobante && Route::has('comprobantes.mostrar'))
            <div class="acciones">
                <a class="boton boton-secundario" href="{{ route('comprobantes.mostrar', ['idPedido' => $pedido->id_pedido]) }}">Ver comprobante</a>
            </div>
        @endif
    </section>

    @if ($pedido->estado === \App\Enums\EstadoPedido::PendientePago && ! $pagoEnRevision)
        <section class="tarjeta">
            <h2>Cancelar pedido</h2>
            <form method="POST" action="{{ route('cliente.pedidos.cancelar', ['idPedido' => $pedido->id_pedido]) }}">
                @csrf
                <div class="campo">
                    <label for="motivo">Motivo (opcional)</label>
                    <input id="motivo" name="motivo" type="text" maxlength="200" value="{{ old('motivo') }}">
                </div>
                <button type="submit" class="boton boton-peligro">Cancelar pedido</button>
            </form>
        </section>
    @endif
@endsection

@unless ($pedido->estado->esFinal())
    @push('scripts')
        <script>
            // Al cambiar el pedido o su pago se recarga la página, porque también cambian sus opciones.
            (function () {
                const estado = @json($pedido->estado->value);
                const pago = @json($pedido->pago?->estado->value);

                const sondeo = window.sondear({
                    url: @json(route('cliente.pedidos.estado', ['idPedido' => $pedido->id_pedido])),
                    intervalo: 5000,
                    alRecibir(datos) {
                        if (datos.estado !== estado || datos.estado_pago !== pago) {
                            sondeo.detener();
                            window.location.reload();
                        }
                    },
                });
            })();
        </script>
    @endpush
@endunless
