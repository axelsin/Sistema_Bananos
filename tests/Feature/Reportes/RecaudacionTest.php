<?php

namespace Tests\Feature\Reportes;

use App\DAO\Contracts\ReporteDAO;
use App\DAO\DTO\ReporteRecaudacion;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\TipoEntrega;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class RecaudacionTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_los_desgloses_coinciden_con_varias_lineas_envio_y_reembolso_de_otro_dia(): void
    {
        $centro = $this->crearSede(['nombre' => 'Centro']);
        $this->crearSede(['nombre' => 'Norte']);
        $this->crearSede(['nombre' => 'Cerrada', 'activa' => false]);
        $jugo = $this->crearProducto('8.00', ['nombre' => 'Jugo']);
        $combo = $this->crearProducto('8.50', ['nombre' => 'Combo']);

        // Dos líneas del mismo producto, otra distinta y el envío: 29.50
        $domicilio = $this->pedido([$jugo, $jugo, $combo], $centro, TipoEntrega::Domicilio, '5.00');
        $pago = $this->cobrar($domicilio, '2026-11-10 10:00');
        $this->reembolsar($pago, '2026-11-11 09:00');

        // Transferencia antigua: 8.50
        $this->cobrar($this->pedido([$combo], $centro), '2026-11-10 11:00', [
            'metodo' => MetodoPago::Transferencia, 'billetera' => null,
        ]);

        // Los pagos pendientes y rechazados no cuentan.
        $this->crearPago($this->pedido([$jugo], $centro));
        $this->crearPago($this->pedido([$jugo], $centro), EstadoPago::Rechazado);

        $reporte = $this->consultar('2026-11-10', '2026-11-11');

        $this->assertSame([], $reporte->descuadres);
        $this->assertSame(['nombre' => 'Total', 'cobrado' => 3800, 'reembolsado' => 2950, 'neto' => 850], $reporte->control);
        $this->assertSame(['10/11/2026' => 3800, '11/11/2026' => -2950], array_column($reporte->dias, 'neto', 'nombre'));
        $this->assertSame(['Centro' => 850, 'Norte' => 0], array_column($reporte->sedes, 'neto', 'nombre'));
        $this->assertSame(['Combo' => 1700, 'Jugo' => 1600, 'Envío' => 500], array_column($reporte->productos, 'cobrado', 'nombre'));
        $this->assertSame(
            ['Efectivo' => 0, 'Tarjeta' => 0, 'Yape' => 0, 'Plin' => 0, 'Transferencia' => 850],
            array_column($reporte->metodos, 'neto', 'nombre'),
        );
    }

    public function test_una_venta_de_las_8_30_de_la_noche_queda_en_el_mismo_dia(): void
    {
        // En UTC ya es 11 de noviembre.
        $this->cobrar($this->pedido([$this->crearProducto()]), '2026-11-10 20:30');

        $this->assertSame(800, $this->consultar('2026-11-10')->control['neto']);
        $this->assertSame(0, $this->consultar('2026-11-11')->control['neto']);
        $this->assertSame(
            ['10/11/2026' => 800, '11/11/2026' => 0],
            array_column($this->consultar('2026-11-10', '2026-11-11')->dias, 'neto', 'nombre'),
        );
    }

    public function test_el_filtro_de_sede_limita_todos_los_desgloses(): void
    {
        $centro = $this->crearSede(['nombre' => 'Centro']);
        $norte = $this->crearSede(['nombre' => 'Norte']);
        $this->cobrar($this->pedido([$this->crearProducto('8.00')], $centro), '2026-11-10 10:00');
        $this->cobrar($this->pedido([$this->crearProducto('9.00')], $norte), '2026-11-10 10:00');

        $reporte = $this->consultar('2026-11-10', idSede: $norte->id_sede);
        $this->assertSame(900, $reporte->control['neto']);
        $this->assertSame(['Norte' => 900], array_column($reporte->sedes, 'neto', 'nombre'));
        $this->assertTrue($reporte->cuadra());

        // Aunque no tenga ventas ese día, se muestra la sede elegida.
        $sinVentas = $this->consultar('2026-11-09', idSede: $norte->id_sede);
        $this->assertSame(['Norte' => 0], array_column($sinVentas->sedes, 'neto', 'nombre'));
        $this->assertTrue($sinVentas->cuadra());
    }

    public function test_un_pedido_antiguo_sin_sede_solo_aparece_sin_filtro(): void
    {
        $sede = $this->crearSede(['nombre' => 'Centro']);
        $pedido = $this->pedido([$this->crearProducto()], $sede);
        $this->cobrar($pedido, '2026-11-10 10:00');

        // Solo en esta prueba: el trigger no permite quitar la sede. Se deshace al terminar.
        DB::statement('ALTER TABLE bananos.pedido DISABLE TRIGGER trg_pedido_sede');
        DB::update('UPDATE bananos.pedido SET id_sede = NULL WHERE id_pedido = ?', [$pedido->id_pedido]);

        $reporte = $this->consultar('2026-11-10');
        $this->assertSame(['Centro' => 0, 'Sin sede' => 800], array_column($reporte->sedes, 'neto', 'nombre'));
        $this->assertTrue($reporte->cuadra());
        $this->assertSame(0, $this->consultar('2026-11-10', idSede: $sede->id_sede)->control['neto']);
    }

    private function consultar(string $desde, ?string $hasta = null, ?int $idSede = null): ReporteRecaudacion
    {
        return $this->app->make(ReporteDAO::class)->recaudacion(
            CarbonImmutable::parse($desde, 'America/Lima'),
            CarbonImmutable::parse($hasta ?? $desde, 'America/Lima'),
            $idSede,
        );
    }

    /** @param list<Producto> $productos */
    private function pedido(
        array $productos,
        ?Sede $sede = null,
        TipoEntrega $tipo = TipoEntrega::Recojo,
        string $envio = '0.00',
    ): Pedido {
        $pedido = $this->crearPedido($tipo, $sede, envio: $envio);
        foreach ($productos as $producto) {
            $this->agregarLinea($pedido, $producto);
        }
        $this->forzarTotales();

        return $pedido->refresh();
    }

    /** @param array<string, mixed> $datos */
    private function cobrar(Pedido $pedido, string $fecha, array $datos = []): Pago
    {
        $pago = $this->crearPago($pedido, datos: $datos);
        $pago->estado = EstadoPago::Verificado;
        $pago->fecha_verificacion = CarbonImmutable::parse($fecha, 'America/Lima');
        $pago->save();

        return $pago->refresh();
    }

    private function reembolsar(Pago $pago, string $fecha): void
    {
        $pago->estado = EstadoPago::Reembolsado;
        $pago->fecha_reembolso = CarbonImmutable::parse($fecha, 'America/Lima');
        $pago->save();
    }
}
