{{-- Campo con su etiqueta, ayuda y error. Los demás atributos pasan al input. --}}
@props(['nombre', 'etiqueta', 'tipo' => 'text', 'valor' => '', 'ayuda' => null])

@php
    $actual = $tipo === 'password' ? '' : old($nombre, $valor);
    // Un formulario alterado puede enviar una lista en lugar de un texto.
    $actual = is_scalar($actual) ? (string) $actual : '';
    $descripcion = trim(($ayuda ? "{$nombre}-ayuda " : '').($errors->has($nombre) ? "{$nombre}-error" : ''));
@endphp

<div class="campo">
    <label for="{{ $nombre }}">{{ $etiqueta }}</label>
    <input id="{{ $nombre }}" name="{{ $nombre }}" type="{{ $tipo }}" value="{{ $actual }}"
        @if ($descripcion !== '') aria-describedby="{{ $descripcion }}" @endif
        @error($nombre) aria-invalid="true" @enderror
        {{ $attributes }}>
    @if ($ayuda)
        <p class="ayuda" id="{{ $nombre }}-ayuda">{{ $ayuda }}</p>
    @endif
    @error($nombre)
        <p class="error-campo" id="{{ $nombre }}-error">{{ $message }}</p>
    @enderror
</div>
