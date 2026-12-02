{{-- Etiqueta con el estado de un pedido. Recibe $estado. --}}
<span @class([
    'etiqueta',
    'etiqueta-aviso' => $estado === \App\Enums\EstadoPedido::PendientePago,
    'etiqueta-exito' => in_array($estado, [\App\Enums\EstadoPedido::Listo, \App\Enums\EstadoPedido::Entregado], true),
    'etiqueta-peligro' => $estado === \App\Enums\EstadoPedido::Cancelado,
])>{{ $estado->etiqueta() }}</span>
