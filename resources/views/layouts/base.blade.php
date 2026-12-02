{{-- Estructura común. Las pantallas usan layouts.invitado, layouts.cliente o layouts.personal. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('titulo')@yield('titulo') | @endif{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @endif
</head>
<body class="@yield('clase')">
    <a class="saltar" href="#contenido">Ir al contenido</a>

    @yield('cabecera')

    <main id="contenido" class="contenido" tabindex="-1">
        @include('layouts._avisos')
        @yield('contenido')
    </main>

    <script src="{{ asset('js/navegacion.js') }}"></script>
    <script src="{{ asset('js/sondeo.js') }}"></script>
    @stack('scripts')
</body>
</html>
