{{-- Enlace del menú. No se muestra si el módulo todavía no tiene la ruta. --}}
@props(['ruta'])

@if (Route::has($ruta))
    <li>
        <a href="{{ route($ruta) }}" @if (request()->routeIs($ruta)) aria-current="page" @endif>{{ $slot }}</a>
    </li>
@endif
