<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class StockPedidoTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_descuenta_la_suma_de_las_lineas_una_sola_vez(): void
    {
        [$pedido, $producto] = $this->pedidoConDosLineas(stock: 5);

        $this->assertTrue($this->descontar($pedido));
        $this->assertFalse($this->descontar($pedido));

        $this->assertSame(2, $this->stock($pedido->id_sede, $producto));
        $this->assertSame([-3], $this->movimientos($pedido, TipoMovimientoInventario::Venta));
    }

    public function test_si_falta_stock_no_descuenta_nada_e_informa_todo(): void
    {
        $pedido = $this->crearPedido();
        [$conStock, $escaso, $sinFila] = [$this->crearProducto(), $this->crearProducto(), $this->crearProducto()];
        $this->cargarStock($pedido->id_sede, $conStock, 10);
        $this->cargarStock($pedido->id_sede, $escaso, 1);
        $this->agregarLinea($pedido, $conStock, 2);
        $this->agregarLinea($pedido, $escaso, 2);
        $this->agregarLinea($pedido, $sinFila);

        try {
            $this->descontar($pedido);
            $this->fail('Debió faltar stock.');
        } catch (StockInsuficienteException $error) {
            $this->assertEqualsCanonicalizing(
                [$escaso->id_producto => 1, $sinFila->id_producto => 0],
                array_column($error->faltantes, 'disponible', 'id_producto'),
            );
        }

        $this->assertSame(10, $this->stock($pedido->id_sede, $conStock));
        $this->assertSame([], $this->movimientos($pedido, TipoMovimientoInventario::Venta));
    }

    public function test_no_usa_el_stock_de_otra_sede(): void
    {
        $pedido = $this->crearPedido();
        $otra = $this->crearSede();
        $producto = $this->crearProducto();
        $this->cargarStock($otra->id_sede, $producto, 10);
        $this->agregarLinea($pedido, $producto);

        try {
            $this->descontar($pedido);
            $this->fail('Debió faltar stock.');
        } catch (StockInsuficienteException) {
            $this->assertSame(10, $this->stock($otra->id_sede, $producto));
        }
    }

    public function test_descuenta_aunque_el_producto_ya_no_este_en_la_carta(): void
    {
        [$pedido, $producto] = $this->pedidoConDosLineas(stock: 3);
        $producto->update(['disponible' => false]);

        $this->assertTrue($this->descontar($pedido));
        $this->assertSame(0, $this->stock($pedido->id_sede, $producto));
    }

    public function test_agotarse_no_cambia_el_producto(): void
    {
        [$pedido, $producto] = $this->pedidoConDosLineas(stock: 3);
        $this->descontar($pedido);

        $this->assertTrue($producto->refresh()->disponible);
    }

    public function test_solo_descuenta_un_pedido_pendiente_de_pago(): void
    {
        [$pedido] = $this->pedidoConDosLineas(stock: 5);
        $this->cambiarEstado($pedido, EstadoPedido::Cancelado);

        $this->expectException(OperacionInventarioInvalidaException::class);
        $this->descontar($pedido);
    }

    public function test_devuelve_una_sola_vez_lo_que_se_desconto(): void
    {
        [$pedido, $producto] = $this->pedidoConDosLineas(stock: 5);
        $this->assertFalse($this->devolver($pedido));

        $this->descontar($pedido);
        $this->crearPago($pedido, EstadoPago::Verificado);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido);

        $this->assertTrue($this->devolver($pedido));
        $this->assertFalse($this->devolver($pedido));
        $this->assertSame(5, $this->stock($pedido->id_sede, $producto));
        $this->assertSame([3], $this->movimientos($pedido, TipoMovimientoInventario::Devolucion));
    }

    public function test_no_devuelve_si_ya_empezo_la_preparacion(): void
    {
        [$pedido, $producto] = $this->pedidoConDosLineas(stock: 5);
        $this->descontar($pedido);
        $this->crearPago($pedido, EstadoPago::Verificado);
        $this->cambiarEstado($pedido, EstadoPedido::Recibido, EstadoPedido::Preparacion);

        $this->assertFalse($this->devolver($pedido));
        $this->assertSame(2, $this->stock($pedido->id_sede, $producto));
    }

    public function test_consulta_todos_los_motivos(): void
    {
        $sede = $this->crearSede();
        [$bien, $oculto, $escaso] = [$this->crearProducto(), $this->crearProducto(), $this->crearProducto()];
        foreach ([$bien, $oculto, $escaso] as $producto) {
            $this->cargarStock($sede->id_sede, $producto, 2);
        }
        $oculto->update(['disponible' => false]);

        $dao = $this->app->make(InventarioDAO::class);
        $this->assertSame([], $dao->consultarFaltantes($sede->id_sede, [$bien->id_producto => 2]));
        $this->assertSame(
            [[$oculto->id_producto, 'producto_no_disponible', 0], [$escaso->id_producto, 'stock_insuficiente', 2]],
            array_map(
                fn (array $faltante) => [$faltante['id_producto'], $faltante['motivo'], $faltante['disponible']],
                $dao->consultarFaltantes($sede->id_sede, [
                    $bien->id_producto => 1, $oculto->id_producto => 1, $escaso->id_producto => 3,
                ]),
            ),
        );

        $sede->update(['activa' => false]);
        $this->assertSame(
            ['sede_inactiva'],
            array_column($dao->consultarFaltantes($sede->id_sede, [$bien->id_producto => 1]), 'motivo'),
        );
    }

    public function test_la_carta_muestra_los_agotados_y_oculta_lo_desactivado(): void
    {
        $sede = $this->crearSede();
        [$conStock, $agotado, $oculto, $deCategoriaInactiva] = array_map(fn () => $this->crearProducto(), range(1, 4));
        $this->cargarStock($sede->id_sede, $conStock, 1);
        $oculto->update(['disponible' => false]);
        Categoria::whereKey($deCategoriaInactiva->id_categoria)->update(['activa' => false]);

        $dao = $this->app->make(ProductoDAO::class);
        $menu = $dao->menuPorSede($sede->id_sede)->flatMap->productos->pluck('disponible_en_sede', 'id_producto');

        $this->assertEqualsCanonicalizing([$conStock->id_producto, $agotado->id_producto], $menu->keys()->all());
        $this->assertTrue($menu[$conStock->id_producto]);
        $this->assertFalse($menu[$agotado->id_producto]);

        $this->assertFalse($dao->buscarParaMenu($agotado->id_producto, $sede->id_sede)->disponible_en_sede);
        $this->assertNull($dao->buscarParaMenu($oculto->id_producto, $sede->id_sede));
        $this->assertNull($dao->buscarParaMenu($deCategoriaInactiva->id_producto, $sede->id_sede));

        $sede->update(['activa' => false]);
        $this->assertCount(0, $dao->menuPorSede($sede->id_sede));
        $this->assertNull($dao->buscarParaMenu($conStock->id_producto, $sede->id_sede));
    }

    /** @return array{Pedido, Producto} el pedido pide 1 + 2 unidades del mismo producto */
    private function pedidoConDosLineas(int $stock): array
    {
        $pedido = $this->crearPedido();
        $producto = $this->crearProducto();
        $this->cargarStock($pedido->id_sede, $producto, $stock);
        $this->agregarLinea($pedido, $producto);
        $this->agregarLinea($pedido, $producto, 2);
        $this->forzarTotales();

        return [$pedido->refresh(), $producto];
    }

    private function cargarStock(int $idSede, Producto $producto, int $stock): void
    {
        (new Inventario)->forceFill([
            'id_sede' => $idSede, 'id_producto' => $producto->id_producto, 'stock' => $stock,
        ])->save();
    }

    private function descontar(Pedido $pedido): bool
    {
        return DB::transaction(fn () => $this->app->make(InventarioDAO::class)->descontarPorPedido($pedido->id_pedido, null));
    }

    private function devolver(Pedido $pedido): bool
    {
        return DB::transaction(fn () => $this->app->make(InventarioDAO::class)->devolverPorPedido($pedido->id_pedido, null));
    }

    private function stock(int $idSede, Producto $producto): int
    {
        return $this->app->make(InventarioDAO::class)->buscar($idSede, $producto->id_producto)->stock;
    }

    /** @return list<int> */
    private function movimientos(Pedido $pedido, TipoMovimientoInventario $tipo): array
    {
        return MovimientoInventario::where('id_pedido', $pedido->id_pedido)->where('tipo', $tipo)->pluck('cantidad')->all();
    }
}
