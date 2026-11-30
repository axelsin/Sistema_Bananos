@if (auth()->check() && Route::has('logout'))
    <form method="POST" action="{{ route('logout') }}" class="salir">
        @csrf
        <button type="submit" class="boton boton-secundario">Salir</button>
    </form>
@endif
