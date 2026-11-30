<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\InventarioDAO;
use App\Enums\RolUsuario;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\InventarioDesactualizadoException;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Sede;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class CambiosStockTest extends DatabaseTestCase
{
    use CreaDatos;

    private InventarioDAO $dao;

    private Sede $sede;

    private Producto $producto;

    private int $idActor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dao = $this->app->make(InventarioDAO::class);
        $this->sede = $this->crearSede();
        $this->producto = $this->crearProducto();
        $this->idActor = $this->crearUsuario(RolUsuario::Administrador)->id_usuario;
    }

    public function test_el_stock_es_la_suma_de_los_movimientos(): void
    {
        $this->assertTrue($this->dao->registrarInicial($this->sede->id_sede, $this->producto->id_producto, 20, 5, 'Prueba'));
        $this->mover(TipoMovimientoInventario::Reposicion, 10);
        $this->mover(TipoMovimientoInventario::Merma, 4);
        $ultimo = $this->contar(contado: 25, esperado: 26);

        $this->assertSame([-1, 25, $this->idActor], [$ultimo->cantidad, $ultimo->stock_resultante, $ultimo->id_usuario]);
        $this->assertSame(25, $this->stock());
        $this->assertSame(25, (int) MovimientoInventario::sum('cantidad'));
    }

    public function test_una_clave_repetida_no_aplica_el_cambio_otra_vez(): void
    {
        $clave = (string) Str::uuid();
        $primero = $this->mover(TipoMovimientoInventario::Reposicion, 5, $clave);
        $repetido = $this->mover(TipoMovimientoInventario::Reposicion, 5, $clave);

        $this->assertTrue($primero->wasRecentlyCreated);
        $this->assertFalse($repetido->wasRecentlyCreated);
        $this->assertSame($primero->id_movimiento, $repetido->id_movimiento);

        // Al repetir una merma o un conteo ya aplicados, el stock es distinto del inicial.
        $merma = (string) Str::uuid();
        $this->mover(TipoMovimientoInventario::Merma, 5, $merma);
        $this->assertFalse($this->mover(TipoMovimientoInventario::Merma, 5, $merma)->wasRecentlyCreated);

        $conteo = (string) Str::uuid();
        $this->contar(contado: 8, esperado: 0, clave: $conteo);
        $this->assertFalse($this->contar(contado: 8, esperado: 0, clave: $conteo)->wasRecentlyCreated);
        $this->assertSame(8, $this->stock());
    }

    public function test_una_clave_usada_no_sirve_para_otro_cambio(): void
    {
        $clave = (string) Str::uuid();
        $this->mover(TipoMovimientoInventario::Reposicion, 5, $clave);

        try {
            $this->mover(TipoMovimientoInventario::Reposicion, 6, $clave);
            $this->fail('Debió rechazar la clave.');
        } catch (OperacionInventarioInvalidaException) {
            $this->assertSame(5, $this->stock());
        }
    }

    public function test_un_conteo_desactualizado_no_cambia_el_stock(): void
    {
        $this->mover(TipoMovimientoInventario::Reposicion, 5);

        try {
            $this->contar(contado: 10, esperado: 4);
            $this->fail('Debió rechazar el conteo.');
        } catch (InventarioDesactualizadoException $error) {
            $this->assertSame(5, $error->stockActual);
            $this->assertSame(5, $this->stock());
        }

        // Sin diferencia no hay movimiento.
        $this->assertNull($this->contar(contado: 5, esperado: 5));
        $this->assertSame(1, MovimientoInventario::count());
    }

    public function test_una_merma_no_puede_superar_el_stock(): void
    {
        $this->expectException(StockInsuficienteException::class);

        $this->mover(TipoMovimientoInventario::Merma, 1);
    }

    public function test_los_cambios_solo_afectan_a_su_sede_y_el_minimo_no_cambia_el_stock(): void
    {
        $otra = $this->crearSede();
        $this->dao->registrarInicial($otra->id_sede, $this->producto->id_producto, 9, 5, 'Prueba');
        $this->mover(TipoMovimientoInventario::Reposicion, 5);
        $this->dao->actualizarMinimo($this->sede->id_sede, $this->producto->id_producto, 2, $this->idActor);

        $id = $this->producto->id_producto;
        $this->assertSame(['stock' => 5, 'stock_minimo' => 2], $this->dao->listarExistencias($this->sede->id_sede)[$id]);
        $this->assertSame(['stock' => 9, 'stock_minimo' => 5], $this->dao->listarExistencias($otra->id_sede)[$id]);
    }

    public function test_las_alertas_cuentan_como_cero_las_filas_que_faltan_y_omiten_lo_oculto(): void
    {
        $this->crearSede(['activa' => false]);
        $this->crearProducto(datos: ['disponible' => false]);
        $normal = $this->crearProducto();
        $this->dao->registrarInicial($this->sede->id_sede, $normal->id_producto, 6, 5, 'Prueba');

        $this->assertSame(
            [[$this->sede->id_sede, $this->producto->id_producto, 0, 5]],
            array_map(
                fn (array $alerta) => [$alerta['id_sede'], $alerta['id_producto'], $alerta['stock'], $alerta['stock_minimo']],
                $this->dao->listarAlertas(),
            ),
        );
    }

    public function test_un_producto_nuevo_recibe_filas_en_cero_en_todas_las_sedes(): void
    {
        $this->crearSede(['activa' => false]);
        DB::transaction(fn () => $this->dao->crearFilas($this->producto->id_producto));

        $this->assertSame([0, 0], Inventario::where('id_producto', $this->producto->id_producto)->pluck('stock')->all());
    }

    public function test_el_stock_inicial_se_carga_una_sola_vez(): void
    {
        $cargar = fn () => $this->dao->registrarInicial($this->sede->id_sede, $this->producto->id_producto, 1, 5, 'Prueba');

        $this->assertTrue($cargar());
        $this->assertFalse($cargar());

        // Si se agota, tampoco se vuelve a cargar.
        $this->mover(TipoMovimientoInventario::Merma, 1);
        $this->assertFalse($cargar());
        $this->assertSame(0, $this->stock());
    }

    public function test_el_seeder_se_puede_repetir_sin_cambiar_el_stock(): void
    {
        $this->seed(DatabaseSeeder::class);
        $fila = Inventario::where('stock', 20)->firstOrFail();
        $this->dao->registrarMovimiento(
            $fila->id_sede, $fila->id_producto, TipoMovimientoInventario::Merma, 3, 'Prueba', (string) Str::uuid(), $this->idActor,
        );

        $antes = Inventario::orderBy('id_inventario')->pluck('stock', 'id_inventario')->all();
        $movimientos = MovimientoInventario::count();
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($antes, Inventario::orderBy('id_inventario')->pluck('stock', 'id_inventario')->all());
        $this->assertSame($movimientos, MovimientoInventario::count());
        foreach ([0, 1, 3] as $caso) {
            $this->assertContains($caso, $antes);
        }
        $this->assertSame(array_sum($antes), (int) MovimientoInventario::sum('cantidad'));
    }

    private function mover(TipoMovimientoInventario $tipo, int $unidades, ?string $clave = null): MovimientoInventario
    {
        return $this->dao->registrarMovimiento(
            $this->sede->id_sede, $this->producto->id_producto, $tipo, $unidades,
            'Prueba', $clave ?? (string) Str::uuid(), $this->idActor,
        );
    }

    private function contar(int $contado, int $esperado, ?string $clave = null): ?MovimientoInventario
    {
        return $this->dao->registrarConteo(
            $this->sede->id_sede, $this->producto->id_producto, $contado, $esperado,
            'Prueba', $clave ?? (string) Str::uuid(), $this->idActor,
        );
    }

    private function stock(): int
    {
        return $this->dao->buscar($this->sede->id_sede, $this->producto->id_producto)->stock;
    }
}
