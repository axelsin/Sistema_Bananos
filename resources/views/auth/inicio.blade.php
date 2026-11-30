@extends($layout)

@section('titulo', 'Inicio')

@section('contenido')
    <section class="tarjeta">
        <h1>Hola, {{ auth()->user()->nombre }}</h1>

        @if ($sinSede)
            <p>Tu cuenta no tiene una sede asignada. Pide a un administrador que la asigne.</p>
        @else
            <p>Tu pantalla principal todavía no está disponible. Usa el menú de arriba.</p>
        @endif
    </section>
@endsection
