@extends('layouts.cliente')

@use('App\Enums\EstadoPago')
@use('App\Enums\EstadoPedido')

@section('titulo', "Pago del pedido #{$pedido->id_pedido}")

@section('contenido')
    <h1>Pago del pedido #{{ $pedido->id_pedido }}</h1>
    <p class="alerta"><strong>Proyecto académico: no realices pagos reales.</strong></p>

    <section class="tarjeta" aria-labelledby="titulo-resumen">
        <h2 id="titulo-resumen">Resumen</h2>
        <p>{{ $pedido->tipo_entrega->etiqueta() }}. Sede: {{ $pedido->sede?->nombre ?? 'Sin sede' }}</p>
        <x-resumen-montos :subtotal="$pedido->subtotal" :envio="$pedido->costo_envio" />
    </section>

    <section class="tarjeta" aria-labelledby="titulo-estado">
        <h2 id="titulo-estado">Estado del pago</h2>
        <p role="status"><span class="etiqueta" id="estado-pago">{{ \App\Models\Pago::etiquetaEstado($pago, $pedido) }}</span></p>

        @if ($pago?->estado === EstadoPago::Reembolsado)
            <p>Se registró la devolución de tu pago y el pedido se canceló.</p>
        @elseif ($pedido->estado !== EstadoPedido::PendientePago)
            <p>Este pedido ya no está pendiente de pago. Su estado es «{{ $pedido->estado->etiqueta() }}».</p>
        @elseif ($pago?->estado === EstadoPago::Rechazado)
            <div class="alerta alerta-error">
                <p><strong>Tu pago fue rechazado.</strong></p>
                <p>Motivo: {{ $pago->motivo_rechazo ?? 'No se indicó.' }}</p>
                <p>Corrige los datos y envíalo otra vez.</p>
            </div>
        @elseif ($pago !== null && ! $puedePagar)
            <p><strong>En revisión.</strong> Caja está revisando tu pago con {{ $pago->etiquetaMedio() }}. Esta página se actualiza sola.</p>
            @if ($pago->referencia)
                <p>Número de operación: {{ $pago->referencia }}</p>
            @endif
        @elseif ($pago !== null)
            <p>Elegiste: <strong>{{ $pago->etiquetaMedio() }}</strong>. Paga S/ {{ $pago->monto }} en la sede. Si lo necesitas, cambia la forma de pago abajo.</p>
        @else
            <p>Elige cómo quieres pagar.</p>
        @endif
    </section>

    @if ($puedePagar)
        @if ($faltantes !== null)
            <p class="alerta alerta-error" role="alert">
                <strong>No pagues todavía:</strong> {{ $faltantes }}. Si ya usaste Yape o Plin, registra el número de operación para que caja lo revise.
            </p>
        @endif

        <form method="POST" action="{{ route('pagos.registrar', $pedido->id_pedido) }}" class="tarjeta">
            @csrf
            <h2>{{ $pago === null ? 'Registrar pago' : 'Cambiar los datos del pago' }}</h2>

            <fieldset class="campo">
                <legend>Forma de pago</legend>
                @foreach ($medios as $medio)
                    <p>
                        <label>
                            <input type="radio" name="medio" value="{{ $medio->value }}" required
                                @checked(old('medio', $pago?->medio()?->value) === $medio->value)>
                            {{ $medio->etiqueta() }}
                        </label>
                    </p>
                @endforeach
                @if ($pedido->tipo_entrega === \App\Enums\TipoEntrega::Domicilio)
                    <p class="ayuda">Los pedidos a domicilio solo se pagan con Yape o Plin.</p>
                @endif
            </fieldset>

            <fieldset class="campo">
                <legend>Solo si pagas con Yape o Plin</legend>
                <p>QR de cobro no configurado.</p>
                <div class="campo">
                    <label for="referencia">Número de operación</label>
                    <input type="text" id="referencia" name="referencia" maxlength="30" autocomplete="off"
                        aria-describedby="ayuda-referencia">
                    <p class="ayuda" id="ayuda-referencia">
                        De 4 a 20 letras, números o guiones. Nunca escribas el número ni otros datos de una tarjeta.
                        Con efectivo o tarjeta, déjalo vacío: se paga en caja.
                    </p>
                </div>
            </fieldset>

            @include('pagos._comprobante', ['sufijo' => ''])

            <button type="submit" class="boton">{{ $pago === null ? 'Registrar pago' : 'Enviar cambios' }}</button>
        </form>
    @endif

    @if (Route::has('cliente.pedidos.show'))
        <p><a href="{{ route('cliente.pedidos.show', $pedido->id_pedido) }}">Ver mi pedido</a></p>
    @endif
@endsection

@if ($pedido->estado === EstadoPedido::PendientePago)
    @push('scripts')
        <script>
            (function () {
                const version = @json($version);
                const sondeo = window.sondear({
                    url: @json(route('pagos.estado', $pedido->id_pedido)),
                    intervalo: 5000,
                    formato: 'json',
                    alRecibir: function (datos) {
                        document.getElementById('estado-pago').textContent = datos.etiqueta;
                        if (datos.version !== version) {
                            sondeo.detener();
                            window.location.reload();
                        }
                    },
                });
            })();
        </script>
    @endpush
@endif
