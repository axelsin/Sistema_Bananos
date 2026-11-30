{{-- Solo para el administrador. PagoDAO vuelve a revisar el estado y los datos. --}}
<form method="POST" action="{{ route('admin.pagos.reembolsar', $pago->id_pago) }}" class="tarjeta">
    @csrf
    <input type="hidden" name="intento" value="{{ $pago->intento }}">
    <h2>Registrar una devolución</h2>
    <p>
        Regístrala después de devolver los S/ {{ $pago->monto }} completos fuera de la aplicación.
        {{ $puedeRevisar ? 'El pedido se cancelará.' : 'El pedido se cancelará, el stock volverá a la sede y el comprobante quedará anulado.' }}
    </p>

    <div class="campo">
        <label for="motivo-reembolso">Motivo</label>
        <textarea id="motivo-reembolso" name="motivo" required minlength="5" maxlength="150"></textarea>
    </div>

    @if ($pago->metodo !== \App\Enums\MetodoPago::Efectivo)
        <div class="campo">
            <label for="referencia-reembolso">Referencia de la devolución</label>
            <input type="text" id="referencia-reembolso" name="referencia" required maxlength="30"
                autocomplete="off" aria-describedby="ayuda-reembolso">
            <p class="ayuda" id="ayuda-reembolso">
                Se guarda en el historial y no cambia la referencia del pago. No escribas datos de tarjetas.
            </p>
        </div>
    @endif

    @if ($puedeRevisar)
        <p>
            <label>
                <input type="checkbox" name="abono_recibido" value="1" required>
                Comprobé que el dinero de este pago sí llegó
            </label>
        </p>
    @endif

    <p>
        <label>
            <input type="checkbox" name="confirmacion" value="1" required>
            Confirmo que ya se devolvió todo el dinero
        </label>
    </p>
    <button type="submit" class="boton boton-peligro">Registrar devolución</button>
</form>
