{{-- Recibe $categorias y $producto (null si es nuevo). No tiene stock: se cambia por sede más abajo. --}}
@php
    // A03 tiene varios formularios: solo se recupera lo escrito en este.
    $hayAnterior = old('formulario') === 'producto';
    $valor = fn (string $campo, int|string|null $actual) => (string) match (true) {
        ! $hayAnterior => $actual,
        is_string(old($campo)) => old($campo),
        default => '',
    };
    $marcado = fn (string $campo, bool $actual) => $hayAnterior ? old($campo) === '1' : $actual;

    $opciones = [
        'disponible' => ['Disponible en la carta de todas las sedes', $producto->disponible ?? true],
        'permite_azucar' => ['Se puede elegir el azúcar', $producto->permite_azucar ?? false],
        'permite_leche' => ['Se puede elegir la leche', $producto->permite_leche ?? false],
        'permite_adiciones' => ['Acepta adiciones', $producto->permite_adiciones ?? false],
    ];
@endphp

<input type="hidden" name="formulario" value="producto">

<div class="rejilla">
    <div class="campo">
        <label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" maxlength="80" required value="{{ $valor('nombre', $producto?->nombre) }}"
               @error('nombre') aria-invalid="true" aria-describedby="error-nombre" @enderror>
        @include('admin.productos._error', ['campo' => 'nombre', 'id' => 'nombre'])
    </div>
    <div class="campo">
        <label for="id-categoria">Categoría</label>
        <select id="id-categoria" name="id_categoria" required
                @error('id_categoria') aria-invalid="true" aria-describedby="error-id-categoria" @enderror>
            <option value="">Elige una</option>
            @foreach ($categorias as $categoria)
                <option value="{{ $categoria->id_categoria }}" @selected($valor('id_categoria', $producto?->id_categoria) === (string) $categoria->id_categoria)>{{ $categoria->nombre }}{{ $categoria->activa ? '' : ' (inactiva: no aparece en la carta)' }}</option>
            @endforeach
        </select>
        @include('admin.productos._error', ['campo' => 'id_categoria', 'id' => 'id-categoria'])
    </div>
    <div class="campo">
        <label for="precio">Precio (S/, con IGV)</label>
        <input id="precio" name="precio" type="number" min="0.01" max="9999.99" step="0.01" required
               value="{{ $valor('precio', $producto?->precio) }}"
               @error('precio') aria-invalid="true" aria-describedby="error-precio" @enderror>
        @include('admin.productos._error', ['campo' => 'precio', 'id' => 'precio'])
    </div>
</div>

<div class="campo">
    <label for="descripcion">Descripción (opcional)</label>
    <textarea id="descripcion" name="descripcion" maxlength="500" rows="3"
              @error('descripcion') aria-invalid="true" aria-describedby="error-descripcion" @enderror>{{ $valor('descripcion', $producto?->descripcion) }}</textarea>
    @include('admin.productos._error', ['campo' => 'descripcion', 'id' => 'descripcion'])
</div>

<fieldset>
    <legend>Opciones</legend>
    @foreach ($opciones as $campo => [$texto, $actual])
        <div class="campo">
            <input type="hidden" name="{{ $campo }}" value="0">
            <label for="{{ $campo }}">
                <input id="{{ $campo }}" name="{{ $campo }}" type="checkbox" value="1" @checked($marcado($campo, $actual))
                       @error($campo) aria-invalid="true" aria-describedby="error-{{ $campo }}" @enderror>
                {{ $texto }}
            </label>
            @include('admin.productos._error', ['campo' => $campo, 'id' => $campo])
        </div>
    @endforeach
</fieldset>

@if ($producto?->imagen_url)
    <p><img src="{{ url($producto->imagen_url) }}" alt="Imagen actual del producto" width="160"></p>
@endif

<div class="campo">
    <label for="imagen">{{ $producto?->imagen_url ? 'Cambiar la imagen (opcional)' : 'Imagen (opcional)' }}</label>
    <input id="imagen" name="imagen" type="file" accept="image/jpeg,image/png,image/webp"
           aria-describedby="ayuda-imagen @error('imagen') error-imagen @enderror" @error('imagen') aria-invalid="true" @enderror>
    <p class="ayuda" id="ayuda-imagen">
        JPG, PNG o WebP de hasta 1 MB y 3000 x 3000 píxeles. Usa una copia sin datos de ubicación.
        Si hay un error en el formulario, tendrás que elegirla otra vez.
    </p>
    @include('admin.productos._error', ['campo' => 'imagen', 'id' => 'imagen'])
</div>

@if ($producto?->imagen_url)
    <div class="campo">
        <label for="quitar-imagen">
            <input id="quitar-imagen" name="quitar_imagen" type="checkbox" value="1" @checked($marcado('quitar_imagen', false))>
            Quitar la imagen actual
        </label>
    </div>
@endif
