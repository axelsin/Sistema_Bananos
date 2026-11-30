@if (session('success'))
    <p class="alerta alerta-exito" role="status">{{ session('success') }}</p>
@endif

@if (session('error'))
    <p class="alerta alerta-error" role="alert">{{ session('error') }}</p>
@endif

@if (isset($errors) && $errors->any())
    <div class="alerta alerta-error" role="alert">
        <p>Revisa lo siguiente:</p>
        <ul>
            @foreach ($errors->all() as $mensaje)
                <li>{{ $mensaje }}</li>
            @endforeach
        </ul>
    </div>
@endif
