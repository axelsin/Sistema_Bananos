{{-- Contenido común de la pantalla y del PDF. Los nombres y precios son los guardados al comprar. --}}
@php($pedido = $comprobante->pedido)

<p>
    <strong>{{ $comprobante->codigo() }}</strong><br>
    RUC emisor: no aplica (demo)<br>
    Sede: {{ $pedido->sede?->nombre ?? 'Sin sede' }}<br>
    Pedido: #{{ $pedido->id_pedido }} ({{ $pedido->tipo_entrega->etiqueta() }})<br>
    Fecha: {{ $comprobante->fecha_emision->timezone('America/Lima')->format('d/m/Y H:i') }}<br>
    @if ($pedido->pago)
        Pago: {{ $pedido->pago->etiquetaMedio() }}<br>
    @endif
    @if ($comprobante->doc_cliente)
        {{ $comprobante->tipo === \App\Enums\TipoComprobante::Factura ? 'RUC' : 'DNI' }} del cliente: {{ $comprobante->doc_cliente }}<br>
    @endif
    @if ($comprobante->razon_social)
        Razón social: {{ $comprobante->razon_social }}
    @endif
</p>

<table class="tabla">
    <thead>
        <tr>
            <th scope="col">Producto</th>
            <th scope="col" class="numero">Cantidad</th>
            <th scope="col" class="numero">Precio</th>
            <th scope="col" class="numero">Importe</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($pedido->detalles->sortBy('id_detalle') as $detalle)
            <tr>
                <td>
                    {{ $detalle->nombre_producto ?? $detalle->producto->nombre }}
                    @foreach ($detalle->adiciones as $adicion)
                        <br>+ {{ $adicion->pivot->nombre }} (S/ {{ $adicion->pivot->precio_unitario }} c/u)
                    @endforeach
                </td>
                <td class="numero">{{ $detalle->cantidad }}</td>
                <td class="numero">S/ {{ $detalle->precio_unitario }}</td>
                <td class="numero">S/ {{ $detalle->subtotal }}</td>
            </tr>
        @endforeach
        @if ($pedido->tipo_entrega === \App\Enums\TipoEntrega::Domicilio)
            <tr>
                <td colspan="3">Envío</td>
                <td class="numero">S/ {{ $pedido->costo_envio }}</td>
            </tr>
        @endif
    </tbody>
    <tfoot>
        <tr>
            <th scope="row" colspan="3">Total</th>
            <td class="numero"><strong>S/ {{ $comprobante->total }}</strong></td>
        </tr>
        <tr>
            <th scope="row" colspan="3">Base sin IGV, incluida en el total</th>
            <td class="numero">S/ {{ $comprobante->subtotal }}</td>
        </tr>
        <tr>
            <th scope="row" colspan="3">IGV (18 %), incluido en el total</th>
            <td class="numero">S/ {{ $comprobante->igv }}</td>
        </tr>
    </tfoot>
</table>

<p><img src="{{ $qr }}" width="180" height="180" alt="Código QR con el aviso de documento académico, el número, la fecha y el total"></p>
