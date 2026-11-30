@extends('layouts.personal')

@use('App\Enums\EstadoPedido')
@use('App\Enums\MedioPago')

@section('titulo', "Pago del pedido #{$pedido->id_pedido}")

@section('contenido')
    <p><a href="{{ route('caja.pagos.index') }}">Volver a pagos</a></p>
    <h1>Pago del pedido #{{ $pedido->id_pedido }}</h1>

    @if ($pedido->estado === EstadoPedido::Cancelado)
        <p class="alerta alerta-error"><strong>Pedido cancelado.</strong> Este pago ya no se puede cobrar, confirmar ni rechazar.</p>
    @endif

    @if ($referenciaRepetida)
        <p class="alerta" role="alert"><strong>Revisa el número de operación:</strong> también aparece en otro pago.</p>
    @endif

    <div class="rejilla">
        <section class="tarjeta" aria-labelledby="titulo-pago">
            <h2 id="titulo-pago">Pago</h2>
            <p>
                Estado: <span class="etiqueta">{{ \App\Models\Pago::etiquetaEstado($pago, $pedido) }}</span><br>
                Forma de pago: <strong>{{ $pago->etiquetaMedio() }}</strong><br>
                Monto: <strong>S/ {{ $pago->monto }}</strong><br>
                Número de operación: {{ $pago->referencia ?? 'No tiene' }}<br>
                Intento: {{ $pago->intento }}<br>
                Comprobante pedido: {{ $pago->tipo_comprobante->etiqueta() }}
                @if ($pago->doc_cliente)
                    <br>DNI o RUC: {{ $pago->doc_cliente }}
                @endif
                @if ($pago->razon_social)
                    <br>Razón social: {{ $pago->razon_social }}
                @endif
                @if ($pago->motivo_rechazo)
                    <br>Motivo del rechazo: {{ $pago->motivo_rechazo }}
                @endif
                @if ($pago->verificador)
                    <br>Revisado por: {{ $pago->verificador->nombre }}
                @endif
            </p>
            @if ($pedido->comprobante)
                <a class="boton boton-secundario" href="{{ route('comprobantes.mostrar', $pedido->id_pedido) }}">Ver comprobante</a>
            @endif
        </section>

        <section class="tarjeta" aria-labelledby="titulo-pedido">
            <h2 id="titulo-pedido">Pedido</h2>
            <p>
                Cliente: {{ $pedido->usuario->nombre }}<br>
                Sede: {{ $pedido->sede?->nombre ?? 'Sin sede' }}<br>
                Entrega: {{ $pedido->tipo_entrega->etiqueta() }}<br>
                Estado: <span class="etiqueta">{{ $pedido->estado->etiqueta() }}</span>
            </p>
            <ul>
                @foreach ($pedido->detalles->sortBy('id_detalle') as $detalle)
                    <li>
                        {{ $detalle->cantidad }} x {{ $detalle->nombre_producto ?? $detalle->producto->nombre }}
                        @foreach ($detalle->adiciones as $adicion)
                            + {{ $adicion->pivot->nombre }}
                        @endforeach
                    </li>
                @endforeach
            </ul>
            <x-resumen-montos :subtotal="$pedido->subtotal" :envio="$pedido->costo_envio" />
        </section>
    </div>

    @if ($puedeRevisar)
        <div class="rejilla">
            <form method="POST" action="{{ route('caja.pagos.verificar', $pago->id_pago) }}" class="tarjeta">
                @csrf
                <input type="hidden" name="intento" value="{{ $pago->intento }}">
                <h2>Confirmar pago</h2>
                <p>Se descuenta el stock, el pedido pasa a cocina y se emite el comprobante de demostración.</p>
                @if ($pago->medio() === MedioPago::Tarjeta)
                    <div class="campo">
                        <label for="referencia-pos">Referencia de la operación del POS</label>
                        <input type="text" id="referencia-pos" name="referencia" required maxlength="30"
                            autocomplete="off" aria-describedby="ayuda-pos">
                        <p class="ayuda" id="ayuda-pos">No escribas el número ni otros datos de la tarjeta.</p>
                    </div>
                @endif
                <button type="submit" class="boton">Confirmar pago</button>
            </form>

            <form method="POST" action="{{ route('caja.pagos.rechazar', $pago->id_pago) }}" class="tarjeta">
                @csrf
                <input type="hidden" name="intento" value="{{ $pago->intento }}">
                <h2>Rechazar pago</h2>
                <div class="campo">
                    <label for="motivo-rechazo">Motivo</label>
                    <textarea id="motivo-rechazo" name="motivo" required minlength="5" maxlength="150"
                        aria-describedby="ayuda-motivo"></textarea>
                    <p class="ayuda" id="ayuda-motivo">El cliente verá este texto. De 5 a 150 caracteres.</p>
                </div>
                <button type="submit" class="boton boton-peligro">Rechazar pago</button>
            </form>
        </div>
    @endif

    @if ($puedeCobrar)
        <section class="tarjeta" aria-labelledby="titulo-cobro">
            <h2 id="titulo-cobro">Cambiar a un cobro en caja</h2>
            @include('caja.pagos._cobro')
        </section>
    @endif

    @includeWhen($puedeReembolsar, 'caja.pagos._reembolso')

    <section class="tarjeta" aria-labelledby="titulo-historial">
        <h2 id="titulo-historial">Historial</h2>
        @if ($pago->historial->isEmpty())
            <p>Este pago no tiene historial.</p>
        @else
            <table class="tabla">
                <thead>
                    <tr>
                        <th scope="col">Fecha</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Intento</th>
                        <th scope="col">Forma de pago</th>
                        <th scope="col">Operación</th>
                        <th scope="col">Motivo</th>
                        <th scope="col">Usuario</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pago->historial as $fila)
                        <tr>
                            <td>{{ $fila->fecha_cambio->format('d/m/Y H:i') }}</td>
                            <td>{{ $fila->estado_nuevo->etiqueta() }}</td>
                            <td>{{ $fila->intento }}</td>
                            <td>{{ MedioPago::desde($fila->metodo, $fila->billetera)?->etiqueta() ?? $fila->metodo->etiqueta() }}</td>
                            <td>{{ $fila->referencia ?? 'No tiene' }}</td>
                            <td>{{ $fila->motivo ?? 'No tiene' }}</td>
                            <td>{{ $fila->usuario?->nombre ?? 'Sistema' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
