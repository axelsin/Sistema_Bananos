{{-- Qué puede hacer cada rol. Debe coincidir con docs/plan-implementacion.md. --}}
<section class="tarjeta" aria-labelledby="permisos-titulo">
    <h2 id="permisos-titulo">Permisos de cada rol</h2>

    <div class="rejilla">
        @foreach ($roles as $rol)
            <div>
                <h3>{{ $rol->etiqueta() }}</h3>
                <ul>
                    @switch($rol)
                        @case(\App\Enums\RolUsuario::Caja)
                            <li>Aprueba o rechaza los pagos y registra los cobros en el local.</li>
                            <li>Entrega los pedidos de recojo o consumo en el local.</li>
                            <li>Cancela pedidos sin pagar, salvo que tengan un pago electrónico en revisión.</li>
                            @break
                        @case(\App\Enums\RolUsuario::Cocina)
                            <li>Ve los pedidos pagados y cómo se personalizaron.</li>
                            <li>Los pasa a preparación y después a listo.</li>
                            @break
                        @case(\App\Enums\RolUsuario::Repartidor)
                            <li>Toma los pedidos a domicilio que están listos.</li>
                            <li>Marca como entregados los pedidos que tomó.</li>
                            @break
                        @case(\App\Enums\RolUsuario::Administrador)
                            <li>Administra los pedidos, los pagos y los reembolsos.</li>
                            <li>Administra las categorías, los productos y el inventario.</li>
                            <li>Administra las cuentas del personal y ve los reportes.</li>
                            @break
                    @endswitch
                    <li>{{ $rol->requiereSede() ? 'Solo ve su sede.' : 'Ve todas las sedes.' }}</li>
                </ul>
            </div>
        @endforeach
    </div>
</section>
