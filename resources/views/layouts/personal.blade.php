@extends('layouts.base')

@section('clase', 'pagina-personal')

@section('cabecera')
    @php
        $usuarioActual = auth()->user();

        $enlaces = match ($usuarioActual?->rol) {
            \App\Enums\RolUsuario::Caja => [
                'caja.pagos.index' => 'Pagos',
                'gestion.pedidos.index' => 'Pedidos',
            ],
            \App\Enums\RolUsuario::Cocina => ['cocina.index' => 'Cocina'],
            \App\Enums\RolUsuario::Repartidor => ['reparto.index' => 'Entregas'],
            \App\Enums\RolUsuario::Administrador => [
                'gestion.pedidos.index' => 'Pedidos',
                'gestion.pedidos.historial' => 'Historial',
                'caja.pagos.index' => 'Pagos',
                'cocina.index' => 'Cocina',
                'reparto.index' => 'Entregas',
                'admin.productos.index' => 'Productos',
                'admin.categorias.index' => 'Categorías',
                'admin.usuarios.index' => 'Usuarios',
                'admin.reportes.index' => 'Reportes',
            ],
            default => [],
        };
    @endphp

    <header class="cabecera">
        <a class="marca" href="{{ url('/') }}">{{ config('app.name') }}</a>

        <nav class="navegacion" aria-label="Menú principal">
            <ul>
                @foreach ($enlaces as $ruta => $texto)
                    <x-enlace-nav :ruta="$ruta">{{ $texto }}</x-enlace-nav>
                @endforeach
            </ul>
        </nav>

        @if ($usuarioActual)
            <p class="usuario-actual">{{ $usuarioActual->nombre }} ({{ $usuarioActual->rol->etiqueta() }})</p>
        @endif

        @include('layouts._salir')
    </header>
@endsection
