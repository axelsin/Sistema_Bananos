{{--
    Stock del producto en una sede. Esta pantalla no se actualiza sola: si stock_esperado
    cambiara sin que el usuario lo viera, un conteo antiguo podría borrar una venta.
--}}
@php
    $estado = \App\Support\EstadoStock::desde($stock, $minimo);

    // Solo se recupera lo que se escribió en el formulario que falló.
    $anterior = fn (string $formulario, string $campo, string $inicial = '') => old('formulario') === $formulario && is_string(old($campo))
        ? old($campo)
        : $inicial;

    // Al corregir un error se mantiene la misma clave, para no aplicar el cambio dos veces.
    $clave = fn (string $formulario) => $errors->getBag($formulario)->has('clave_operacion')
        ? (string) Str::uuid()
        : $anterior($formulario, 'clave_operacion', (string) Str::uuid());

    // Lo contado y el stock que se mostró al contar se recuperan juntos o no se recuperan.
    $conteoValido = ! $errors->conteo->hasAny(['stock_contado', 'stock_esperado']);
    $esperado = $conteoValido ? $anterior('conteo', 'stock_esperado', (string) $stock) : (string) $stock;
    $contado = $conteoValido ? $anterior('conteo', 'stock_contado') : '';
@endphp

<section id="stock" aria-labelledby="titulo-stock">
    <h2 id="titulo-stock">Stock por sede</h2>

    <form method="GET" action="{{ route('admin.productos.edit', ['idProducto' => $producto->id_producto]) }}#stock" class="tarjeta">
        <div class="campo">
            <label for="sede">Sede</label>
            <select id="sede" name="sede">
                @foreach ($sedes as $opcion)
                    <option value="{{ $opcion->id_sede }}" @selected($opcion->id_sede === $sede?->id_sede)>
                        {{ $opcion->nombre }}@unless ($opcion->activa) (inactiva)@endunless
                    </option>
                @endforeach
            </select>
        </div>
        <button class="boton boton-secundario" type="submit">Ver stock</button>
    </form>

    @if ($sede === null)
        <p class="alerta">No hay ninguna sede activa. Elige una sede para ver su stock.</p>
    @else
        <p>
            <strong>{{ $sede->nombre }}:</strong> {{ $stock }} unidades, con un mínimo de {{ $minimo }}.
            <span class="etiqueta {{ $estado->clase() }}">{{ $estado->etiqueta() }}</span>
        </p>

        <div class="rejilla">
            <form method="POST" action="{{ route('admin.inventario.movimientos.store', ['idSede' => $sede->id_sede, 'idProducto' => $producto->id_producto]) }}" class="tarjeta" autocomplete="off">
                @csrf
                <input type="hidden" name="formulario" value="movimiento">
                <input type="hidden" name="clave_operacion" value="{{ $clave('movimiento') }}">
                <h3>Reposición o merma</h3>
                @include('admin.productos._error', ['campo' => 'clave_operacion', 'id' => 'clave-movimiento', 'bolsa' => 'movimiento'])

                <div class="campo">
                    <label for="tipo">Tipo</label>
                    <select id="tipo" name="tipo" required @error('tipo', 'movimiento') aria-invalid="true" aria-describedby="error-tipo" @enderror>
                        @foreach ([\App\Enums\TipoMovimientoInventario::Reposicion, \App\Enums\TipoMovimientoInventario::Merma] as $tipo)
                            <option value="{{ $tipo->value }}" @selected($anterior('movimiento', 'tipo') === $tipo->value)>{{ $tipo->etiqueta() }}</option>
                        @endforeach
                    </select>
                    @include('admin.productos._error', ['campo' => 'tipo', 'id' => 'tipo', 'bolsa' => 'movimiento'])
                </div>
                <div class="campo">
                    <label for="unidades">Unidades</label>
                    <input id="unidades" name="unidades" type="number" min="1" max="9999" step="1" required
                           value="{{ $anterior('movimiento', 'unidades') }}"
                           @error('unidades', 'movimiento') aria-invalid="true" aria-describedby="error-unidades" @enderror>
                    <p class="ayuda">La reposición suma y la merma resta.</p>
                    @include('admin.productos._error', ['campo' => 'unidades', 'id' => 'unidades', 'bolsa' => 'movimiento'])
                </div>
                <div class="campo">
                    <label for="motivo-movimiento">Motivo</label>
                    <input id="motivo-movimiento" name="motivo" minlength="5" maxlength="200" required
                           value="{{ $anterior('movimiento', 'motivo') }}"
                           @error('motivo', 'movimiento') aria-invalid="true" aria-describedby="error-motivo-movimiento" @enderror>
                    @include('admin.productos._error', ['campo' => 'motivo', 'id' => 'motivo-movimiento', 'bolsa' => 'movimiento'])
                </div>
                <button class="boton" type="submit">Registrar movimiento</button>
            </form>

            <form method="POST" action="{{ route('admin.inventario.conteos.store', ['idSede' => $sede->id_sede, 'idProducto' => $producto->id_producto]) }}" class="tarjeta" autocomplete="off">
                @csrf
                <input type="hidden" name="formulario" value="conteo">
                <input type="hidden" name="clave_operacion" value="{{ $clave('conteo') }}">
                <input type="hidden" name="stock_esperado" value="{{ $esperado }}">
                <h3>Conteo físico</h3>
                <p class="ayuda">
                    Abre esta página antes de contar. No cuentes lo apartado para pedidos pagados, porque ya se descontó.
                    Si el stock cambia mientras tanto, tendrás que contar otra vez.
                </p>
                @include('admin.productos._error', ['campo' => 'clave_operacion', 'id' => 'clave-conteo', 'bolsa' => 'conteo'])
                @include('admin.productos._error', ['campo' => 'stock_esperado', 'id' => 'stock-esperado', 'bolsa' => 'conteo'])

                <p>Stock al empezar el conteo: {{ $esperado }}</p>
                <div class="campo">
                    <label for="stock-contado">Unidades contadas</label>
                    <input id="stock-contado" name="stock_contado" type="number" min="0" max="2147483647" step="1" required
                           value="{{ $contado }}"
                           @error('stock_contado', 'conteo') aria-invalid="true" aria-describedby="error-stock-contado" @enderror>
                    @include('admin.productos._error', ['campo' => 'stock_contado', 'id' => 'stock-contado', 'bolsa' => 'conteo'])
                </div>
                <div class="campo">
                    <label for="motivo-conteo">Motivo</label>
                    <input id="motivo-conteo" name="motivo" minlength="5" maxlength="200" required
                           value="{{ $anterior('conteo', 'motivo') }}"
                           @error('motivo', 'conteo') aria-invalid="true" aria-describedby="error-motivo-conteo" @enderror>
                    @include('admin.productos._error', ['campo' => 'motivo', 'id' => 'motivo-conteo', 'bolsa' => 'conteo'])
                </div>
                <button class="boton" type="submit">Registrar conteo</button>
            </form>

            <form method="POST" action="{{ route('admin.inventario.minimo', ['idSede' => $sede->id_sede, 'idProducto' => $producto->id_producto]) }}" class="tarjeta" autocomplete="off">
                @csrf
                @method('PATCH')
                <input type="hidden" name="formulario" value="minimo">
                <h3>Stock mínimo</h3>

                <div class="campo">
                    <label for="stock-minimo">Avisar cuando queden estas unidades o menos</label>
                    <input id="stock-minimo" name="stock_minimo" type="number" min="0" max="9999" step="1" required
                           value="{{ $anterior('minimo', 'stock_minimo', (string) $minimo) }}"
                           @error('stock_minimo', 'minimo') aria-invalid="true" aria-describedby="error-stock-minimo" @enderror>
                    @include('admin.productos._error', ['campo' => 'stock_minimo', 'id' => 'stock-minimo', 'bolsa' => 'minimo'])
                </div>
                <button class="boton" type="submit">Guardar mínimo</button>
            </form>
        </div>
    @endif
</section>
