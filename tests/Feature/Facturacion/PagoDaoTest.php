<?php

namespace Tests\Feature\Facturacion;

use App\DAO\Contracts\PagoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Enums\TipoComprobante;
use App\Enums\TipoEntrega;
use App\Exceptions\ReglaNegocioException;
use App\Models\Comprobante;
use App\Models\HistorialPago;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\SerieComprobante;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class PagoDaoTest extends DatabaseTestCase
{
    use CreaDatos;

    private Sede $sede;

    private Producto $producto;

    private Usuario $cliente;

    private Usuario $cajero;

    private Usuario $administrador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sede = $this->crearSede();
        $this->producto = $this->crearProducto('8.00');
        $this->cliente = $this->crearUsuario();
        $this->cajero = $this->crearUsuario(RolUsuario::Caja, $this->sede);
        $this->administrador = $this->crearUsuario(RolUsuario::Administrador);

        foreach (['boleta' => 'DB01', 'factura' => 'DF01'] as $tipo => $nombre) {
            (new SerieComprobante)->forceFill([
                'id_sede' => $this->sede->id_sede, 'tipo' => $tipo, 'serie' => $nombre,
            ])->save();
        }
        (new Inventario)->forceFill([
            'id_sede' => $this->sede->id_sede, 'id_producto' => $this->producto->id_producto, 'stock' => 10,
        ])->save();
    }

    public function test_confirmar_dos_veces_da_el_mismo_resultado(): void
    {
        $pedido = $this->pedido(2);
        $pago = $this->registrar($pedido);
        $this->assertSame('16.00', $pago->monto);

        $primero = $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero);
        $segundo = $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero);

        $this->assertSame('DB01-00000001', $primero->codigo());
        $this->assertSame($primero->id_comprobante, $segundo->id_comprobante);
        $this->assertSame(['13.56', '2.44', '16.00'], [$primero->subtotal, $primero->igv, $primero->total]);
        $this->assertSame(1, $this->ultimoNumero());
        $this->assertSame(8, $this->stock());
        $this->assertSame(1, MovimientoInventario::count());
        $this->assertSame(EstadoPedido::Recibido, $pedido->refresh()->estado);

        $pago->refresh();
        $this->assertSame(EstadoPago::Verificado, $pago->estado);
        $this->assertSame($this->cajero->id_usuario, $pago->id_verificador);
        $this->assertNotNull($pago->fecha_verificacion);
        $this->assertSame([[null, 'pendiente'], ['pendiente', 'verificado']], $this->historial($pago));
    }

    public function test_si_falta_stock_se_deshace_todo_y_el_pago_sigue_pendiente(): void
    {
        $pedido = $this->pedido(11);
        $pago = $this->registrar($pedido);

        $this->assertRegla('El pago sigue pendiente', fn () => $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero));

        $this->assertSame(EstadoPago::Pendiente, $pago->refresh()->estado);
        $this->assertNull($pago->id_verificador);
        $this->assertSame(EstadoPedido::PendientePago, $pedido->refresh()->estado);
        $this->assertSame(10, $this->stock());
        $this->assertSame(0, $this->ultimoNumero());
        $this->assertSame(0, Comprobante::count());
        $this->assertSame([[null, 'pendiente']], $this->historial($pago));
    }

    public function test_sin_stock_se_detiene_el_cobro_en_caja_pero_no_la_billetera(): void
    {
        $pedido = $this->pedido(11);
        $efectivo = ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta'];

        $this->assertRegla('no alcanza el stock', fn () => $this->dao()->registrar($pedido->id_pedido, $this->cliente->id_usuario, $efectivo));
        $this->assertRegla('no alcanza el stock', fn () => $this->dao()->registrarCobro($pedido->id_pedido, 0, $efectivo, $this->cajero));
        $this->assertSame(0, Pago::count());

        $this->assertSame(EstadoPago::Pendiente, $this->registrar($pedido)->estado);
    }

    public function test_un_pedido_ya_creado_se_paga_aunque_luego_se_desactive_algo(): void
    {
        $pedido = $this->pedido(2);
        $this->producto->update(['disponible' => false]);
        $this->sede->update(['activa' => false]);

        $this->assertSame([], $this->dao()->consultarFaltantes($pedido));
        $pago = $this->registrar($pedido, ['medio' => 'efectivo']);
        $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero);

        $this->assertSame(8, $this->stock());
    }

    public function test_el_stock_se_revisa_sumando_las_lineas_del_mismo_producto(): void
    {
        $pedido = $this->pedido(6);
        $this->agregarLinea($pedido, $this->producto, 5);
        $this->forzarTotales();

        $faltantes = $this->dao()->consultarFaltantes($pedido);

        $this->assertSame([11, 10], [$faltantes[0]['solicitado'], $faltantes[0]['disponible']]);
    }

    public function test_no_se_decide_sobre_un_intento_anterior(): void
    {
        $pago = $this->registrar($this->pedido(), ['medio' => 'efectivo']);
        $cambiado = $this->registrar($pago->pedido, ['medio' => 'tarjeta']);
        $this->assertSame(2, $cambiado->intento);

        $this->assertRegla('El pago cambió', fn () => $this->dao()->confirmar($pago->id_pago, 1, 'POS-1234', $this->cajero));
        $this->assertRegla('El pago cambió', fn () => $this->dao()->rechazar($pago->id_pago, 1, 'No llegó', $this->cajero));
        $this->assertRegla('El pago cambió', fn () => $this->dao()->registrarCobro(
            $pago->id_pedido, 1, ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta'], $this->cajero,
        ));

        // La tarjeta necesita la referencia del POS.
        $this->assertRegla('número de operación', fn () => $this->dao()->confirmar($pago->id_pago, 2, null, $this->cajero));
        $this->dao()->confirmar($pago->id_pago, 2, 'pos-1234', $this->cajero);
        $this->assertSame('POS-1234', $pago->refresh()->referencia);
    }

    public function test_repetir_los_mismos_datos_no_cambia_nada(): void
    {
        $pedido = $this->pedido();
        $efectivo = ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta'];

        $primero = $this->dao()->registrarCobro($pedido->id_pedido, 0, $efectivo, $this->cajero);
        $segundo = $this->dao()->registrarCobro($pedido->id_pedido, 0, $efectivo, $this->cajero);

        $this->assertSame($primero->id_pago, $segundo->id_pago);
        $this->assertSame(1, $segundo->intento);
        $this->assertSame(1, HistorialPago::count());
    }

    public function test_un_pago_con_billetera_en_revision_no_se_cambia(): void
    {
        $pedido = $this->pedido();
        $pago = $this->registrar($pedido, ['referencia' => 'op 12345']);
        $this->registrar($pedido, ['referencia' => 'OP12345']);

        $this->assertRegla('en revisión', fn () => $this->registrar($pedido, ['referencia' => 'OP99999']));
        $this->assertRegla('en revisión', fn () => $this->registrar($pedido, ['medio' => 'efectivo']));

        $this->assertSame(['OP12345', 1], [$pago->refresh()->referencia, $pago->intento]);
        $this->assertSame(1, HistorialPago::count());
    }

    public function test_una_operacion_de_billetera_solo_confirma_un_pago(): void
    {
        $primero = $this->registrar($this->pedido(), ['referencia' => 'OP12345']);
        $segundo = $this->registrar($this->pedido(), ['referencia' => 'OP12345']);
        $this->assertTrue($this->dao()->tieneReferenciaRepetida($segundo));

        $this->dao()->confirmar($primero->id_pago, 1, null, $this->cajero);
        $this->assertRegla('Esta operación ya se usó en otro pago', fn () => $this->dao()->confirmar($segundo->id_pago, 1, null, $this->cajero));

        $this->assertSame(EstadoPago::Pendiente, $segundo->refresh()->estado);
        $this->assertSame(1, $this->ultimoNumero());
        $this->assertSame(9, $this->stock());
    }

    public function test_caja_no_ve_ni_cambia_pagos_de_otra_sede(): void
    {
        $pago = $this->registrar($this->pedido());
        $otro = $this->crearUsuario(RolUsuario::Caja, $this->crearSede());

        $this->assertNull($this->dao()->buscarParaCaja($pago->id_pago, $otro));
        $this->assertCount(0, $this->dao()->listarParaCaja($otro));
        $this->assertCount(1, $this->dao()->listarParaCaja($this->cajero));
        $this->assertCount(1, $this->dao()->listarParaCaja($this->administrador));

        foreach ([
            fn () => $this->dao()->confirmar($pago->id_pago, 1, null, $otro),
            fn () => $this->dao()->rechazar($pago->id_pago, 1, 'No llegó', $otro),
        ] as $operacion) {
            $this->assertNoEncontrado($operacion);
        }
        $this->assertSame(EstadoPago::Pendiente, $pago->refresh()->estado);
    }

    public function test_un_cliente_no_paga_el_pedido_de_otro(): void
    {
        $pedido = $this->pedido();
        $otro = $this->crearUsuario();

        $this->assertNull($this->dao()->buscarPedidoDeCliente($pedido->id_pedido, $otro->id_usuario));
        $this->assertNoEncontrado(fn () => $this->dao()->registrar($pedido->id_pedido, $otro->id_usuario, [
            'medio' => 'efectivo', 'tipo_comprobante' => 'boleta',
        ]));
    }

    public function test_domicilio_no_acepta_efectivo_ni_tarjeta(): void
    {
        $pedido = $this->pedido(1, TipoEntrega::Domicilio);

        foreach (['efectivo', 'tarjeta'] as $medio) {
            $this->assertRegla('solo se pagan con Yape o Plin', fn () => $this->registrar($pedido, ['medio' => $medio]));
        }
    }

    public function test_el_pago_de_un_pedido_cancelado_no_se_cobra_ni_cambia(): void
    {
        $pedido = $this->pedido();
        $pago = $this->registrar($pedido, ['medio' => 'efectivo']);
        $this->cambiarEstado($pedido, EstadoPedido::Cancelado);
        $cobro = ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta'];

        foreach ([
            // Son los mismos datos, pero el pedido ya no se puede pagar.
            fn () => $this->registrar($pedido, ['medio' => 'efectivo']),
            fn () => $this->dao()->registrarCobro($pedido->id_pedido, 1, $cobro, $this->cajero),
            fn () => $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero),
            fn () => $this->dao()->rechazar($pago->id_pago, 1, 'Pedido cancelado', $this->cajero),
        ] as $operacion) {
            $this->assertRegla('ya no está pendiente de pago', $operacion);
        }

        $this->assertSame([EstadoPago::Pendiente, 1], [$pago->refresh()->estado, $pago->intento]);
        $this->assertSame(1, HistorialPago::count());
        foreach ([[], ['estado' => 'pendiente'], ['estado' => 'sin_pago']] as $filtros) {
            $this->assertCount(0, $this->dao()->listarParaCaja($this->cajero, $filtros));
        }
    }

    public function test_la_lista_incluye_los_pedidos_pendientes_sin_pago(): void
    {
        $sinPago = $this->pedido();
        $conPago = $this->registrar($this->pedido());
        $ids = fn (array $filtros = []) => $this->dao()->listarParaCaja($this->cajero, $filtros)->pluck('id_pedido')->all();

        // Primero van los pagos que ya se pueden revisar.
        $this->assertSame([$conPago->id_pedido, $sinPago->id_pedido], $ids());
        $this->assertSame([$sinPago->id_pedido], $ids(['estado' => 'sin_pago']));
        $this->assertSame([$conPago->id_pedido], $ids(['estado' => 'pendiente']));
        $this->assertSame([], $ids(['estado' => 'verificado']));
    }

    public function test_un_pago_rechazado_se_corrige_en_la_misma_fila(): void
    {
        $pago = $this->registrar($this->pedido(), ['referencia' => 'OP11111']);

        $rechazado = $this->dao()->rechazar($pago->id_pago, 1, 'La operación no existe', $this->cajero);
        $this->assertSame(EstadoPago::Rechazado, $rechazado->estado);
        $this->assertSame($this->cajero->id_usuario, $rechazado->id_verificador);
        $this->assertSame(1, $this->cliente->notificaciones()->where('mensaje', 'like', '%La operación no existe')->count());
        $this->assertRegla('ya fue revisado', fn () => $this->dao()->rechazar($pago->id_pago, 1, 'Otra vez', $this->cajero));

        $corregido = $this->registrar($pago->pedido, ['referencia' => 'OP22222']);
        $this->assertSame($pago->id_pago, $corregido->id_pago);
        $this->assertSame([EstadoPago::Pendiente, 2, 'OP22222'], [$corregido->estado, $corregido->intento, $corregido->referencia]);
        $this->assertNull($corregido->motivo_rechazo);
        $this->assertNull($corregido->id_verificador);
        $this->assertNull($corregido->fecha_verificacion);

        $this->assertSame([[null, 'pendiente'], ['pendiente', 'rechazado'], ['rechazado', 'pendiente']], $this->historial($pago));
        $this->assertSame(['OP11111', 'OP11111', 'OP22222'], $pago->historial()->orderBy('id_historial_pago')->pluck('referencia')->all());
    }

    public function test_el_reembolso_devuelve_el_stock_y_anula_el_comprobante_una_sola_vez(): void
    {
        $pedido = $this->pedido(2);
        $pago = $this->registrar($pedido, [
            'referencia' => 'OP12345', 'tipo_comprobante' => 'factura',
            'doc_cliente' => '20000000001', 'razon_social' => 'Empresa de prueba',
        ]);
        $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero);
        $verificacion = $pago->refresh()->fecha_verificacion;
        $datos = ['motivo' => 'El cliente canceló', 'referencia' => 'dev-0001'];

        $this->assertRegla('número de operación', fn () => $this->dao()->reembolsar($pago->id_pago, 1, ['motivo' => 'Sin referencia'], $this->administrador));
        $this->dao()->reembolsar($pago->id_pago, 1, $datos, $this->administrador);
        $reembolsado = $this->dao()->reembolsar($pago->id_pago, 1, $datos, $this->administrador);

        $this->assertSame(EstadoPago::Reembolsado, $reembolsado->estado);
        $this->assertSame('OP12345', $reembolsado->referencia);
        $this->assertNotNull($reembolsado->fecha_reembolso);
        // Los datos de la verificación original se conservan.
        $this->assertSame($this->cajero->id_usuario, $reembolsado->id_verificador);
        $this->assertEquals($verificacion, $reembolsado->fecha_verificacion);

        $this->assertSame(10, $this->stock());
        $this->assertSame(2, MovimientoInventario::count());
        $this->assertSame(EstadoPedido::Cancelado, $pedido->refresh()->estado);

        $comprobante = Comprobante::sole();
        $this->assertSame(TipoComprobante::Factura, $comprobante->tipo);
        $this->assertSame('DF01-00000001', $comprobante->codigo());
        $this->assertTrue($comprobante->anulado);
        $this->assertSame($this->administrador->id_usuario, $comprobante->id_usuario_anulacion);

        $filas = $pago->historial()->orderBy('id_historial_pago')->get();
        $this->assertCount(3, $filas);
        $this->assertSame(['DEV-0001', 'El cliente canceló'], [$filas[2]->referencia, $filas[2]->motivo]);
    }

    /** Sin la fecha de verificación, el reporte restaría el reembolso sin haber contado el cobro. */
    public function test_reembolsar_un_pago_en_revision_guarda_la_verificacion_en_el_mismo_update(): void
    {
        $pedido = $this->pedido();
        $pago = $this->registrar($pedido, ['referencia' => 'OP12345']);
        $datos = ['motivo' => 'No hay stock', 'referencia' => 'DEV-0001'];

        $this->assertRegla('Confirma que el dinero llegó', fn () => $this->dao()->reembolsar($pago->id_pago, 1, $datos, $this->administrador));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $reembolsado = $this->dao()->reembolsar($pago->id_pago, 1, $datos + ['abono_recibido' => true], $this->administrador);
        $cambios = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql) => str_starts_with($sql, 'update "pago"'),
        ));
        DB::disableQueryLog();

        $this->assertCount(1, $cambios);
        foreach (['"estado"', '"id_verificador"', '"fecha_verificacion"'] as $columna) {
            $this->assertStringContainsString($columna, $cambios[0]);
        }

        $this->assertSame(EstadoPago::Reembolsado, $reembolsado->estado);
        $this->assertSame($this->administrador->id_usuario, $reembolsado->id_verificador);
        $this->assertNotNull($reembolsado->fecha_verificacion);
        $this->assertNotNull($reembolsado->fecha_reembolso);
        $this->assertLessThan(60, abs($reembolsado->fecha_verificacion->diffInSeconds($reembolsado->fecha_reembolso)));
        $this->assertSame('OP12345', $reembolsado->referencia);

        $this->assertSame([[null, 'pendiente'], ['pendiente', 'reembolsado']], $this->historial($pago));
        $this->assertSame(EstadoPedido::Cancelado, $pedido->refresh()->estado);
        $this->assertSame(10, $this->stock());
        $this->assertSame(0, Comprobante::count());
    }

    public function test_no_se_reembolsa_en_otros_estados(): void
    {
        $datos = ['motivo' => 'No corresponde', 'referencia' => 'DEV-0001', 'abono_recibido' => true];
        $reembolsar = fn (Pago $pago) => fn () => $this->dao()->reembolsar($pago->id_pago, $pago->intento, $datos, $this->administrador);

        $efectivo = $this->registrar($this->pedido(), ['medio' => 'efectivo']);
        $this->assertRegla('no se puede reembolsar', $reembolsar($efectivo));

        $rechazado = $this->registrar($this->pedido());
        $this->dao()->rechazar($rechazado->id_pago, 1, 'No llegó', $this->cajero);
        $this->assertRegla('no se puede reembolsar', $reembolsar($rechazado));

        $enPreparacion = $this->registrar($pedido = $this->pedido());
        $this->dao()->confirmar($enPreparacion->id_pago, 1, null, $this->cajero);
        $this->cambiarEstado($pedido->refresh(), EstadoPedido::Preparacion);
        $this->assertRegla('no se puede reembolsar', $reembolsar($enPreparacion));
    }

    public function test_si_falta_la_serie_se_deshace_toda_la_confirmacion(): void
    {
        SerieComprobante::query()->delete();
        $pago = $this->registrar($this->pedido());

        $this->assertRegla('no tiene una serie', fn () => $this->dao()->confirmar($pago->id_pago, 1, null, $this->cajero));

        $this->assertSame(EstadoPago::Pendiente, $pago->refresh()->estado);
        $this->assertSame(10, $this->stock());
    }

    private function dao(): PagoDAO
    {
        return app(PagoDAO::class);
    }

    private function pedido(int $cantidad = 1, TipoEntrega $tipo = TipoEntrega::Recojo): Pedido
    {
        $pedido = $this->crearPedido($tipo, $this->sede, $this->cliente);
        $this->agregarLinea($pedido, $this->producto, $cantidad);
        $this->forzarTotales();

        return $pedido->refresh();
    }

    /** @param array<string, string> $datos */
    private function registrar(Pedido $pedido, array $datos = []): Pago
    {
        return $this->dao()->registrar($pedido->id_pedido, $this->cliente->id_usuario, $datos + [
            'medio' => 'yape', 'referencia' => "OP-{$pedido->id_pedido}-000", 'tipo_comprobante' => 'boleta',
        ]);
    }

    private function stock(): int
    {
        return (int) Inventario::sole()->stock;
    }

    private function ultimoNumero(): int
    {
        return (int) SerieComprobante::where('serie', 'DB01')->value('ultimo_numero');
    }

    /** @return list<array{string|null, string}> */
    private function historial(Pago $pago): array
    {
        return $pago->historial()->orderBy('id_historial_pago')->get()
            ->map(fn (HistorialPago $fila) => [$fila->estado_anterior?->value, $fila->estado_nuevo->value])
            ->all();
    }

    /** Usa un savepoint para que la prueba pueda continuar después del error. */
    private function assertRegla(string $texto, Closure $operacion): void
    {
        try {
            DB::transaction($operacion);
        } catch (ReglaNegocioException $error) {
            $this->assertStringContainsString($texto, $error->getMessage());

            return;
        }

        $this->fail("La operación debió rechazarse: {$texto}");
    }

    private function assertNoEncontrado(Closure $operacion): void
    {
        try {
            DB::transaction($operacion);
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('La operación debió responder 404.');
    }
}
