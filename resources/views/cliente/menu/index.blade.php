@extends('layouts.cliente')

@section('titulo', 'Carta')

@section('contenido')
    <h1>Carta de {{ $sede->nombre }}</h1>
    <p><a href="{{ route('cliente.sedes.index') }}">Cambiar de sede</a></p>

    <nav class="acciones" aria-label="Categorías">
        <a class="boton {{ $idCategoria === null ? '' : 'boton-secundario' }}"
            href="{{ route('cliente.menu.index') }}" @if ($idCategoria === null) aria-current="page" @endif>Todas</a>
        @foreach ($categorias as $categoria)
            <a class="boton {{ $idCategoria === $categoria->id_categoria ? '' : 'boton-secundario' }}"
                href="{{ route('cliente.menu.index', ['categoria' => $categoria->id_categoria]) }}"
                @if ($idCategoria === $categoria->id_categoria) aria-current="page" @endif>{{ $categoria->nombre }}</a>
        @endforeach
    </nav>

    <div id="menu" data-sedes-url="{{ route('cliente.sedes.index') }}" @if (Route::has('sedes.disponibilidad')) data-disponibilidad-url="{{ route('sedes.disponibilidad', ['idSede' => $sede->id_sede]) }}" @endif>
        @forelse ($visibles as $categoria)
            <section aria-labelledby="categoria-{{ $categoria->id_categoria }}">
                <h2 id="categoria-{{ $categoria->id_categoria }}">{{ $categoria->nombre }}</h2>
                <div class="rejilla">
                    @foreach ($categoria->productos as $producto)
                        @if (View::exists('cliente.menu._producto'))
                            @include('cliente.menu._producto', ['producto' => $producto])
                        @endif
                    @endforeach
                </div>
            </section>
        @empty
            <p class="alerta">No hay productos para mostrar.</p>
        @endforelse
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/disponibilidad-menu.js') }}" defer></script>
@endpush
