@extends('layouts.personal')

@section('titulo', 'Pagos')

@section('contenido')
    <h1>Pagos</h1>

    <form method="GET" action="{{ route('caja.pagos.index') }}" class="tarjeta">
        <div class="rejilla">
            <div class="campo">
                <label for="estado">Mostrar</label>
                <select id="estado" name="estado">
                    <option value="">Por cobrar o revisar</option>
                    @foreach ($estados as $valor => $texto)
                        <option value="{{ $valor }}" @selected(($filtros['estado'] ?? null) === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            @if ($sedes !== null)
                <div class="campo">
                    <label for="id_sede">Sede</label>
                    <select id="id_sede" name="id_sede">
                        <option value="">Todas las sedes</option>
                        @foreach ($sedes as $sede)
                            <option value="{{ $sede->id_sede }}" @selected((int) ($filtros['id_sede'] ?? 0) === $sede->id_sede)>{{ $sede->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
        <button type="submit" class="boton">Filtrar</button>
    </form>

    @if ($pedidos->isEmpty())
        <p class="tarjeta">No hay pedidos para mostrar.</p>
    @else
        <div class="tarjeta">
            <table class="tabla">
                <thead>
                    <tr>
                        <th scope="col">Pedido</th>
                        <th scope="col">Cliente</th>
                        <th scope="col">Sede y entrega</th>
                        <th scope="col" class="numero">Total</th>
                        <th scope="col">Pago</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pedidos as $pedido)
                        <tr>
                            <td>#{{ $pedido->id_pedido }}<br>{{ $pedido->fecha_hora->format('d/m/Y H:i') }}</td>
                            <td>{{ $pedido->usuario->nombre }}</td>
                            <td>{{ $pedido->sede?->nombre ?? 'Sin sede' }}<br>{{ $pedido->tipo_entrega->etiqueta() }}</td>
                            <td class="numero">S/ {{ $pedido->total }}</td>
                            <td>
                                <span class="etiqueta">{{ \App\Models\Pago::etiquetaEstado($pedido->pago, $pedido) }}</span>
                                @if ($pedido->pago)
                                    <br>{{ $pedido->pago->etiquetaMedio() }}
                                @endif
                            </td>
                            <td>
                                @if ($pedido->pago)
                                    <a class="boton boton-secundario" href="{{ route('caja.pagos.mostrar', $pedido->pago->id_pago) }}">Ver pago<span class="solo-lectores"> del pedido #{{ $pedido->id_pedido }}</span></a>
                                @elseif ($pedido->estado !== \App\Enums\EstadoPedido::PendientePago)
                                    No se puede cobrar
                                @elseif (\App\Enums\MedioPago::Efectivo->sirvePara($pedido->tipo_entrega))
                                    <details>
                                        <summary>Cobrar el pedido #{{ $pedido->id_pedido }}</summary>
                                        @include('caja.pagos._cobro', ['pago' => null])
                                    </details>
                                @else
                                    El cliente debe pagar con Yape o Plin
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $pedidos->links('layouts.paginacion') }}
    @endif
@endsection
