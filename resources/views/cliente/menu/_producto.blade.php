{{--
    Tarjeta de un producto de la carta. Recibe $producto de ProductoDAO::menuPorSede().
    Va dentro de un elemento con data-disponibilidad-url; ver public/js/disponibilidad-menu.js.
--}}
@php
    $enlace = Route::has('cliente.menu.show') ? route('cliente.menu.show', [$producto->id_producto]) : null;
@endphp

<article class="tarjeta" data-producto-id="{{ $producto->id_producto }}">
    <img src="{{ $producto->imagen_url ? url($producto->imagen_url) : asset('img/producto-sin-imagen.svg') }}"
         alt="" width="320" height="240" loading="lazy">

    <h3>{{ $producto->nombre }}</h3>

    @if ($producto->descripcion)
        <p>{{ $producto->descripcion }}</p>
    @endif

    <p><strong>S/ {{ $producto->precio }}</strong></p>

    <p class="etiqueta etiqueta-peligro" data-agotado @if ($producto->disponible_en_sede) hidden @endif>Agotado</p>

    @if ($enlace)
        <div class="acciones">
            {{-- Un enlace sin href no se puede abrir. El script lo recupera de data-url. --}}
            <a class="boton" role="link" data-accion data-url="{{ $enlace }}"
               @if ($producto->disponible_en_sede) href="{{ $enlace }}" @else aria-disabled="true" @endif>
                Elegir<span class="solo-lectores">: {{ $producto->nombre }}</span>
            </a>
        </div>
    @endif
</article>
