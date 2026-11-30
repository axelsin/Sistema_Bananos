@extends('layouts.personal')

@section('titulo', 'Productos')

@section('contenido')
    <div @if ($sede) data-estado-url="{{ route('admin.inventario.estado', ['sede' => $sede->id_sede]) }}" @endif>
        <h1>Productos e inventario</h1>

        <div class="acciones">
            <a class="boton" href="{{ route('admin.productos.create') }}">Nuevo producto</a>
        </div>

        <form method="GET" action="{{ route('admin.productos.index') }}" class="tarjeta">
            <div class="rejilla">
                <div class="campo">
                    <label for="sede">Sede</label>
                    <select id="sede" name="sede">
                        @foreach ($sedes as $opcion)
                            <option value="{{ $opcion->id_sede }}" @selected($opcion->id_sede === $sede?->id_sede)>{{ $opcion->nombre }}{{ $opcion->activa ? '' : ' (inactiva)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="campo">
                    <label for="categoria">Categoría</label>
                    <select id="categoria" name="categoria">
                        <option value="">Todas</option>
                        @foreach ($categorias as $categoria)
                            <option value="{{ $categoria->id_categoria }}" @selected($categoria->id_categoria === (int) ($filtros['categoria'] ?? 0))>{{ $categoria->nombre }}{{ $categoria->activa ? '' : ' (inactiva)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="campo">
                    <label for="disponible">Estado en la carta</label>
                    <select id="disponible" name="disponible">
                        <option value="">Todos</option>
                        <option value="1" @selected(($filtros['disponible'] ?? null) === '1')>Disponible</option>
                        <option value="0" @selected(($filtros['disponible'] ?? null) === '0')>No disponible</option>
                    </select>
                </div>
                <div class="campo">
                    <label for="buscar">Nombre</label>
                    <input id="buscar" name="buscar" type="search" maxlength="80" value="{{ $filtros['buscar'] ?? '' }}">
                </div>
            </div>
            <div class="campo">
                <label>
                    <input type="checkbox" name="solo_alertas" value="1" @checked(! empty($filtros['solo_alertas']))>
                    Solo los que tienen una alerta en la sede elegida
                </label>
            </div>
            <div class="acciones">
                <button class="boton" type="submit">Filtrar</button>
                <a class="boton boton-secundario" href="{{ route('admin.productos.index') }}">Limpiar</a>
            </div>
        </form>

        @if ($sede === null)
            <p class="alerta">No hay ninguna sede activa. Elige una sede para ver su stock.</p>
        @endif

        <section class="tarjeta" aria-labelledby="titulo-productos">
            <h2 id="titulo-productos">{{ $sede ? "Stock en {$sede->nombre}" : 'Lista de productos' }}</h2>

            @if ($productos->isEmpty())
                <p>No hay productos con estos filtros.</p>
            @else
                <table class="tabla">
                    <thead>
                        <tr>
                            <th scope="col">Producto</th>
                            <th scope="col">Categoría</th>
                            <th scope="col" class="numero">Precio</th>
                            <th scope="col">En la carta</th>
                            @if ($sede)
                                <th scope="col" class="numero">Stock</th>
                                <th scope="col" class="numero">Mínimo</th>
                                <th scope="col">Estado del stock</th>
                            @endif
                            <th scope="col">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($productos as $producto)
                            @php
                                $stock = $existencias[$producto->id_producto]['stock'] ?? 0;
                                $minimo = $existencias[$producto->id_producto]['stock_minimo'] ?? \App\DAO\Contracts\InventarioDAO::MINIMO_POR_DEFECTO;
                                $estado = \App\Support\EstadoStock::desde($stock, $minimo);
                            @endphp
                            <tr data-fila-producto="{{ $producto->id_producto }}">
                                <th scope="row">
                                    <img src="{{ $producto->imagen_url ? url($producto->imagen_url) : asset('img/producto-sin-imagen.svg') }}"
                                         alt="" width="64" height="48" loading="lazy"><br>
                                    {{ $producto->nombre }}
                                </th>
                                <td>{{ $producto->categoria->nombre }}{{ $producto->categoria->activa ? '' : ' (inactiva)' }}</td>
                                <td class="numero">S/ {{ $producto->precio }}</td>
                                <td>{{ $producto->disponible ? 'Disponible' : 'No disponible' }}</td>
                                @if ($sede)
                                    <td class="numero" data-stock>{{ $stock }}</td>
                                    <td class="numero" data-minimo>{{ $minimo }}</td>
                                    <td><span class="etiqueta {{ $estado->clase() }}" data-estado>{{ $estado->etiqueta() }}</span></td>
                                @endif
                                <td>
                                    <a href="{{ route('admin.productos.edit', array_filter(['idProducto' => $producto->id_producto, 'sede' => $sede?->id_sede])) }}">Editar<span class="solo-lectores"> {{ $producto->nombre }}</span></a>
                                    <form method="POST" action="{{ route('admin.productos.disponibilidad', ['idProducto' => $producto->id_producto]) }}" class="acciones">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="disponible" value="{{ $producto->disponible ? '0' : '1' }}">
                                        <button class="boton boton-secundario" type="submit">{{ $producto->disponible ? 'Quitar de la carta' : 'Mostrar en la carta' }}<span class="solo-lectores">: {{ $producto->nombre }}</span></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                {{ $productos->links() }}
            @endif
        </section>

        @include('admin.productos._alertas')
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/inventario-admin.js') }}"></script>
@endpush
