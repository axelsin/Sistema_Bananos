<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de recaudación</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; }
        h1 { font-size: 16px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        caption { text-align: left; font-size: 12px; font-weight: bold; padding: 4px 0; }
        th, td { border: 1px solid #999; padding: 4px; text-align: right; }
        th:first-child, td:first-child { text-align: left; }
        thead th, tfoot th, tfoot td { background: #eee; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Reporte de recaudación</h1>
    <p>
        @foreach ($encabezado as $nombre => $valor)
            <strong>{{ $nombre }}:</strong> {{ $valor }}<br>
        @endforeach
    </p>
    <p>
        <strong>Cobrado:</strong> S/ {{ $reporte::decimal($reporte->control['cobrado']) }}<br>
        <strong>Reembolsado:</strong> S/ {{ $reporte::decimal($reporte->control['reembolsado']) }}<br>
        <strong>Neto:</strong> S/ {{ $reporte::decimal($reporte->control['neto']) }}
    </p>

    @foreach ($reporte->desgloses() as $titulo => $desglose)
        @include('admin.reportes._tabla')
    @endforeach
</body>
</html>
