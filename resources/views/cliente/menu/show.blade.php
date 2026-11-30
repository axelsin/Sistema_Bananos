@extends('layouts.cliente')

@section('titulo', $producto->nombre)

@section('contenido')
    <p><a href="{{ route('cliente.menu.index') }}">Volver a la carta</a></p>

    <section class="tarjeta">
        <h1>{{ $producto->nombre }}</h1>
        <p>Sede: {{ $sede->nombre }}</p>
        @if ($producto->descripcion)
            <p>{{ $producto->descripcion }}</p>
        @endif
        <p><strong>S/ {{ $producto->precio }}</strong></p>

        @if (! $producto->disponible_en_sede)
            <p><span class="etiqueta etiqueta-peligro">Agotado</span></p>
        @endif

        <form method="POST" action="{{ route('cliente.carrito.items.store') }}">
            @csrf
            <input type="hidden" name="id_sede" value="{{ $sede->id_sede }}">
            <input type="hidden" name="id_producto" value="{{ $producto->id_producto }}">

            @if ($producto->permite_azucar)
                <div class="campo">
                    <label for="nivel_azucar">Azúcar</label>
                    <select id="nivel_azucar" name="nivel_azucar" required @disabled(! $producto->disponible_en_sede)>
                        <option value="">Elige una opción</option>
                        @foreach ($nivelesAzucar as $nivel)
                            <option value="{{ $nivel->value }}" @selected(old('nivel_azucar') === $nivel->value)>{{ $nivel->etiqueta() }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($producto->permite_leche)
                <div class="campo">
                    <label for="tipo_leche">Leche</label>
                    <select id="tipo_leche" name="tipo_leche" required @disabled(! $producto->disponible_en_sede)>
                        <option value="">Elige una opción</option>
                        @foreach ($tiposLeche as $leche)
                            <option value="{{ $leche->value }}" @selected(old('tipo_leche') === $leche->value)>{{ $leche->etiqueta() }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($adiciones->isNotEmpty())
                <fieldset class="campo" @disabled(! $producto->disponible_en_sede)>
                    <legend>Adiciones (opcional, hasta 10)</legend>
                    @foreach ($adiciones as $adicion)
                        <p>
                            <label>
                                <input type="checkbox" name="adiciones[]" value="{{ $adicion->id_adicion }}"
                                    @checked(in_array((string) $adicion->id_adicion, (array) old('adiciones', []), true))>
                                {{ $adicion->nombre }} (+ S/ {{ $adicion->precio }})
                            </label>
                        </p>
                    @endforeach
                </fieldset>
            @endif

            <div class="campo">
                <label for="observacion">Observación (opcional)</label>
                <input id="observacion" name="observacion" maxlength="150" value="{{ old('observacion') }}"
                    @disabled(! $producto->disponible_en_sede)>
            </div>

            <div class="campo">
                <label for="cantidad">Cantidad</label>
                <input id="cantidad" name="cantidad" type="number" min="1" max="20" required
                    value="{{ old('cantidad', 1) }}" @disabled(! $producto->disponible_en_sede)>
            </div>

            <button class="boton" type="submit" @disabled(! $producto->disponible_en_sede)>
                {{ $producto->disponible_en_sede ? 'Agregar al carrito' : 'Agotado' }}
            </button>
        </form>
    </section>
@endsection
