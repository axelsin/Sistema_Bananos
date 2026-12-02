<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $comprobante->titulo() }} {{ $comprobante->codigo() }}</title>
    <style>
        @page { margin: 100px 40px 40px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; }
        h1 { font-size: 18px; }
        /* dompdf repite los elementos fijos en todas las páginas. */
        .aviso { position: fixed; top: -75px; left: 0; right: 0; padding: 8px; border: 1px solid #000; text-align: center; font-weight: bold; }
        .tabla { width: 100%; border-collapse: collapse; }
        .tabla th, .tabla td { border: 1px solid #999; padding: 4px; text-align: left; }
        .tabla .numero { text-align: right; }
        .tabla tfoot { display: table-row-group; }
    </style>
</head>
<body>
    <div class="aviso">
        {{ $comprobante::AVISO }}
        @if ($comprobante->anulado)
            <br>ANULADO
        @endif
    </div>

    <h1>{{ $comprobante->titulo() }}</h1>
    @include('comprobantes._documento')
</body>
</html>
