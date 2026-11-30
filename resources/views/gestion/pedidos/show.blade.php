@extends('layouts.personal')

@section('titulo', 'Pedido #'.$pedido->id_pedido)

@section('contenido')
    <h1>Pedido #{{ $pedido->id_pedido }}</h1>

    <div class="acciones">
        <a class="boton boton-secundario" href="{{ route('gestion.pedidos.index') }}">Volver a pedidos</a>
        @include('gestion._cambiar-estado')
        @if ($pedido->pago && Route::has('caja.pagos.mostrar'))
            <a class="boton boton-secundario" href="{{ route('caja.pagos.mostrar', ['idPago' => $pedido->pago->id_pago]) }}">Ver pago</a>
        @elseif (! $pedido->pago && Route::has('caja.pagos.index'))
            <a class="boton boton-secundario" href="{{ route('caja.pagos.index') }}">Ir a pagos</a>
        @endif
    </div>

    <div class="rejilla">
        <section class="tarjeta">
            <h2>Datos del pedido</h2>
            <p>@include('gestion._estado', ['estado' => $pedido->estado])</p>
            <dl>
                <dt>Fecha</dt>
                <dd>{{ $pedido->fecha_hora->format('d/m/Y H:i') }}</dd>
                <dt>Sede</dt>
                <dd>{{ $pedido->sede?->nombre ?? 'Sin sede' }}</dd>
                <dt>Entrega</dt>
                <dd>{{ $pedido->tipo_entrega->etiqueta() }}</dd>
                @if ($pedido->direccion_entrega)
                    <dt>Dirección</dt>
                    <dd>{{ $pedido->direccion_entrega }}</dd>
                @endif
                <dt>Cliente</dt>
                <dd>{{ $pedido->usuario->nombre }}</dd>
                <dt>Teléfono</dt>
                <dd>{{ $pedido->usuario->telefono ?? 'No registrado' }}</dd>
                <dt>Pago</dt>
                <dd>{{ $pedido->pago?->estado->etiqueta() ?? 'Sin registrar' }}</dd>
                @if ($pedido->cocinero)
                    <dt>Preparado por</dt>
                    <dd>{{ $pedido->cocinero->nombre }}</dd>
                @endif
                @if ($pedido->repartidor)
                    <dt>Repartidor</dt>
                    <dd>{{ $pedido->repartidor->nombre }}</dd>
                @endif
                @if ($pedido->motivo_cancelacion)
                    <dt>Motivo de la cancelación</dt>
                    <dd>{{ $pedido->motivo_cancelacion }}</dd>
                @endif
            </dl>
        </section>

        <section class="tarjeta">
            <h2>Productos</h2>
            <ul>
                @foreach ($pedido->detalles as $detalle)
                    <li>@include('gestion._linea')<br>S/ {{ $detalle->subtotal }}</li>
                @endforeach
            </ul>
            @if ($pedido->observaciones)
                <p><strong>Nota del pedido:</strong> {{ $pedido->observaciones }}</p>
            @endif
            <x-resumen-montos :subtotal="$pedido->subtotal" :envio="$pedido->costo_envio" />
        </section>

        <section class="tarjeta">
            <h2>Historial</h2>
            <ol>
                @foreach ($pedido->historial as $cambio)
                    <li>
                        <strong>{{ $cambio->estado_nuevo->etiqueta() }}</strong><br>
                        {{ $cambio->fecha_cambio->format('d/m/Y H:i') }}, {{ $cambio->usuario?->nombre ?? 'Sistema' }}
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    @if ($pedido->estado === \App\Enums\EstadoPedido::PendientePago)
        <section class="tarjeta">
            <h2>Cancelar pedido</h2>
            @if ($pagoEnRevision)
                <p>Hay un pago en revisión. Primero hay que aprobarlo o rechazarlo.</p>
            @else
                <form method="POST" action="{{ route('gestion.pedidos.cancelar', ['idPedido' => $pedido->id_pedido]) }}">
                    @csrf
                    <div class="campo">
                        <label for="motivo">Motivo</label>
                        <input id="motivo" name="motivo" type="text" maxlength="200" required value="{{ old('motivo') }}">
                    </div>
                    <button type="submit" class="boton boton-peligro">Cancelar pedido</button>
                </form>
            @endif
        </section>
    @endif
@endsection
