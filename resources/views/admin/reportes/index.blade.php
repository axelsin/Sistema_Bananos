@extends('layouts.personal')

@section('titulo', 'Reportes')

@section('contenido')
    <h1>Reporte de recaudación</h1>

    <form method="GET" action="{{ route('admin.reportes.index') }}" class="tarjeta">
        <div class="rejilla">
            <div class="campo">
                <label for="desde">Desde</label>
                <input type="date" id="desde" name="desde" required
                       value="{{ is_string($desde = old('desde', $filtros['desde'])) ? $desde : '' }}">
            </div>
            <div class="campo">
                <label for="hasta">Hasta</label>
                <input type="date" id="hasta" name="hasta" required aria-describedby="ayuda-fechas"
                       value="{{ is_string($hasta = old('hasta', $filtros['hasta'])) ? $hasta : '' }}">
            </div>
            <div class="campo">
                <label for="id_sede">Sede</label>
                <select id="id_sede" name="id_sede">
                    <option value="">Todas las sedes</option>
                    @foreach ($sedes as $sede)
                        <option value="{{ $sede->id_sede }}" @selected(old('id_sede', $filtros['id_sede'] ?? null) == $sede->id_sede)>
                            {{ $sede->nombre }}{{ $sede->activa ? '' : ' (inactiva)' }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
        <p id="ayuda-fechas">Puedes consultar hasta 31 días, en hora de Lima.</p>
        <div class="acciones">
            <button type="submit" class="boton">Consultar</button>
        </div>
    </form>

    @if ($reporte)
        @unless ($reporte->cuadra())
            <div class="alerta alerta-error" role="alert">
                <strong>Advertencia: los totales no coinciden.</strong>
                Estos desgloses no suman el total de los pagos: {{ implode(', ', $reporte->descuadres) }}.
                No uses estas cifras. Las descargas están bloqueadas hasta que se revisen los datos.
            </div>
        @endunless

        <section class="tarjeta">
            <h2>Resumen</h2>
            <p>
                Del {{ $reporte->desde->format('d/m/Y') }} al {{ $reporte->hasta->format('d/m/Y') }}.
                Cada cobro se cuenta el día en que se verifica el pago, y cada reembolso se resta el día en que se hace.
            </p>
            <dl>
                <dt>Cobrado</dt>
                <dd>S/ {{ $reporte::decimal($reporte->control['cobrado']) }}</dd>
                <dt>Reembolsado</dt>
                <dd>S/ {{ $reporte::decimal($reporte->control['reembolsado']) }}</dd>
                <dt>Neto</dt>
                <dd><strong>S/ {{ $reporte::decimal($reporte->control['neto']) }}</strong></dd>
            </dl>
            @if ($reporte->cuadra())
                <div class="acciones">
                    <a class="boton boton-secundario" href="{{ route('admin.reportes.excel', $filtros) }}">Descargar Excel</a>
                    <a class="boton boton-secundario" href="{{ route('admin.reportes.pdf', $filtros) }}">Descargar PDF</a>
                </div>
            @endif
        </section>

        @foreach ($reporte->desgloses() as $titulo => $desglose)
            <section class="tarjeta">
                @include('admin.reportes._tabla')
            </section>
        @endforeach
    @endif
@endsection
