@extends('layouts.base')

@section('clase', 'pagina-cliente')

@section('cabecera')
    <header class="cabecera">
        <a class="marca" href="{{ url('/') }}">{{ config('app.name') }}</a>

        <nav class="navegacion" aria-label="Menú principal">
            <ul>
                <x-enlace-nav ruta="cliente.menu.index">Menú</x-enlace-nav>
                <x-enlace-nav ruta="cliente.sedes.index">Sedes</x-enlace-nav>
                <x-enlace-nav ruta="cliente.carrito.index">Carrito</x-enlace-nav>
                <x-enlace-nav ruta="cliente.pedidos.index">Mis pedidos</x-enlace-nav>
                <x-enlace-nav ruta="cliente.notificaciones.index">
                    Notificaciones
                    <span id="contador-notificaciones" class="contador" hidden></span>
                </x-enlace-nav>
            </ul>
        </nav>

        @include('layouts._salir')
    </header>

    @if (Route::has('cliente.notificaciones.nuevas'))
        <div id="avisos-cliente" class="avisos-flotantes" role="status"
            data-url="{{ route('cliente.notificaciones.nuevas') }}"
            data-url-notificaciones="{{ Route::has('cliente.notificaciones.index') ? route('cliente.notificaciones.index') : '' }}"></div>

        @push('scripts')
            <script src="{{ asset('js/avisos-cliente.js') }}"></script>
        @endpush
    @endif
@endsection
