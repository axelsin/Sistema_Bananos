<table class="tabla">
    <caption>{{ $titulo }}</caption>
    <thead>
        <tr>
            <th scope="col">{{ $desglose['columna'] }}</th>
            <th scope="col" class="numero">Cobrado (S/)</th>
            <th scope="col" class="numero">Reembolsado (S/)</th>
            <th scope="col" class="numero">Neto (S/)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($desglose['filas'] as $fila)
            <tr>
                <td>{{ $fila['nombre'] }}</td>
                <td class="numero">{{ $reporte::decimal($fila['cobrado']) }}</td>
                <td class="numero">{{ $reporte::decimal($fila['reembolsado']) }}</td>
                <td class="numero">{{ $reporte::decimal($fila['neto']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        @foreach (array_filter([$desglose['subtotal'], $desglose['total']]) as $fila)
            <tr>
                <th scope="row">{{ $fila['nombre'] }}</th>
                <td class="numero">{{ $reporte::decimal($fila['cobrado']) }}</td>
                <td class="numero">{{ $reporte::decimal($fila['reembolsado']) }}</td>
                <td class="numero">{{ $reporte::decimal($fila['neto']) }}</td>
            </tr>
        @endforeach
    </tfoot>
</table>
