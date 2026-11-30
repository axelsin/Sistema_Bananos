{{-- Cobro en efectivo o con tarjeta. $pago es null si el pedido aún no tiene pago. --}}
<form method="POST" action="{{ route('caja.pagos.registrar', $pedido->id_pedido) }}">
    @csrf
    <input type="hidden" name="intento" value="{{ $pago?->intento ?? 0 }}">

    <fieldset class="campo">
        <legend>Forma de pago</legend>
        @foreach ([\App\Enums\MedioPago::Efectivo, \App\Enums\MedioPago::Tarjeta] as $medio)
            <p>
                <label>
                    <input type="radio" name="medio" value="{{ $medio->value }}" required
                        @checked(old('medio', $pago?->medio()?->value) === $medio->value)>
                    {{ $medio->etiqueta() }}
                </label>
            </p>
        @endforeach
    </fieldset>

    @include('pagos._comprobante', ['sufijo' => "-{$pedido->id_pedido}"])

    <button type="submit" class="boton">Registrar cobro</button>
</form>
