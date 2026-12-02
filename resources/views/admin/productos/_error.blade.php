{{-- Recibe $campo, $id (el del control) y, si hace falta, $bolsa. --}}
@error($campo, $bolsa ?? 'default')
    <p class="error-campo" id="error-{{ $id }}">{{ $message }}</p>
@enderror
