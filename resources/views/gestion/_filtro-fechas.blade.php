{{-- Filtros de los historiales. Recibe $ruta, $sedes y $filtros (ya validados). --}}
<form method="GET" action="{{ route($ruta) }}" class="tarjeta">
    <div class="rejilla">
        <div class="campo">
            <label for="desde">Desde</label>
            <input id="desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}">
        </div>
        <div class="campo">
            <label for="hasta">Hasta</label>
            <input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}">
        </div>
        <div class="campo">
            <label for="id_sede">Sede</label>
            <select id="id_sede" name="id_sede">
                <option value="">Todas</option>
                @foreach ($sedes as $sede)
                    <option value="{{ $sede->id_sede }}" @selected($sede->id_sede === (int) ($filtros['id_sede'] ?? 0))>{{ $sede->nombre }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="acciones">
        <button type="submit" class="boton">Filtrar</button>
        <a class="boton boton-secundario" href="{{ route($ruta) }}">Quitar filtros</a>
    </div>
</form>
