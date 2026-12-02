<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\CategoriaDAO;
use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\RolUsuario;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\InventarioDesactualizadoException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class AdminStockTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private const CLAVE = '11111111-1111-4111-8111-111111111111';

    private const MOVIMIENTO = [
        'formulario' => 'movimiento', 'tipo' => 'merma', 'unidades' => '3',
        'motivo' => 'Fruta malograda', 'clave_operacion' => self::CLAVE,
    ];

    private const CONTEO = [
        'formulario' => 'conteo', 'stock_contado' => '7', 'stock_esperado' => '9',
        'motivo' => 'Conteo del día', 'clave_operacion' => self::CLAVE,
    ];

    private MockInterface $inventarios;

    private MockInterface $productos;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('login')) {
            Route::middleware('web')->get('/login', fn () => 'login')->name('login');
            Route::getRoutes()->refreshNameLookups();
        }

        $sede = (new Sede)->forceFill(['id_sede' => 3, 'nombre' => 'Sede Centro', 'activa' => true]);
        $categoria = (new Categoria)->forceFill(['id_categoria' => 2, 'nombre' => 'Jugos', 'activa' => true]);
        $producto = (new Producto)->forceFill([
            'id_producto' => 5, 'id_categoria' => 2, 'nombre' => 'Jugo <b>', 'descripcion' => null, 'precio' => '8.00',
            'imagen_url' => null, 'disponible' => true,
            'permite_azucar' => true, 'permite_leche' => false, 'permite_adiciones' => false,
        ])->setRelation('categoria', $categoria);

        $this->inventarios = $this->mock(InventarioDAO::class);
        $this->productos = $this->mock(ProductoDAO::class);
        $this->productos->allows('buscar')->andReturnUsing(fn (int $id) => $id === 5 ? $producto : null);
        $this->productos->allows('paginar')->andReturn(new LengthAwarePaginator([$producto], 1, 20))->byDefault();
        $this->mock(CategoriaDAO::class)->allows('listar')->andReturn(new Collection([$categoria]));
        $sedes = $this->mock(SedeDAO::class);
        $sedes->allows('listar')->andReturn(new Collection([$sede]));
        $sedes->allows('buscar')->andReturnUsing(fn (int $id) => $id === 3 ? $sede : null);

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
    }

    public function test_solo_entra_el_administrador(): void
    {
        $rutas = collect(Route::getRoutes())->filter(
            fn ($ruta) => preg_match('/^admin\.(productos|categorias|inventario)\./', (string) $ruta->getName()),
        );
        $this->assertGreaterThanOrEqual(6, $rutas->count());

        foreach ($rutas as $ruta) {
            $this->assertNotContains('DELETE', $ruta->methods());
            $url = '/'.str_replace(['{idSede}', '{idProducto}', '{idCategoria}'], ['3', '5', '2'], $ruta->uri());

            foreach ([RolUsuario::Cliente, RolUsuario::Caja, RolUsuario::Cocina, RolUsuario::Repartidor] as $rol) {
                $this->actingAs($this->usuarioEnMemoria($rol))
                    ->call($ruta->methods()[0], $url)
                    ->assertForbidden();
            }
        }

        $this->app['auth']->forgetGuards();
        $this->get('/admin/productos')->assertRedirect(route('login'));
    }

    public function test_a02_muestra_el_stock_de_la_sede_y_las_alertas(): void
    {
        $this->inventarios->expects('listarAlertas')->andReturn([$this->alerta()]);
        $this->inventarios->expects('listarExistencias')->with(3)->andReturn([5 => ['stock' => 2, 'stock_minimo' => 5]]);

        $this->get('/admin/productos')
            ->assertOk()
            ->assertSee('Stock en Sede Centro')
            ->assertSee('Jugo &lt;b&gt;', false)
            ->assertDontSee('Jugo <b>', false)
            ->assertSee('data-estado>Bajo</span>', false)
            ->assertSee(route('admin.inventario.estado', ['sede' => 3]))
            ->assertSee('Stock: 2. Mínimo: 5.');
    }

    public function test_el_filtro_de_alertas_solo_usa_la_sede_elegida(): void
    {
        $this->inventarios->allows('listarExistencias')->andReturn([]);
        $this->inventarios->expects('listarAlertas')
            ->andReturn([$this->alerta(), ['id_sede' => 4, 'id_producto' => 8] + $this->alerta()]);
        $this->productos->expects('paginar')
            ->withArgs(fn (...$argumentos) => ($argumentos['ids'] ?? $argumentos[3]) === [5])
            ->andReturn(new LengthAwarePaginator([], 0, 20));

        $this->get('/admin/productos?sede=3&solo_alertas=1')->assertOk()->assertSee('No hay productos con estos filtros.');
    }

    public function test_un_filtro_invalido_vuelve_a_la_lista_sin_filtros(): void
    {
        $this->get('/admin/productos?sede=abc&page=0')
            ->assertRedirect(route('admin.productos.index'))
            ->assertSessionHasErrors(['sede', 'page']);
        $this->getJson('/admin/inventario/estado?sede=99999999999')->assertUnprocessable();
    }

    public function test_una_sede_o_un_producto_desconocido_responde_404(): void
    {
        $this->inventarios->allows('listarAlertas')->andReturn([]);

        $this->get('/admin/productos?sede=99')->assertNotFound();
        $this->get('/admin/productos/99/editar')->assertNotFound();
        $this->getJson('/admin/inventario/estado')->assertNotFound();
        $this->post('/admin/inventario/99/5/movimientos', self::MOVIMIENTO)->assertNotFound();
        $this->post('/admin/inventario/3/99/conteos', self::CONTEO)->assertNotFound();
    }

    public function test_el_estado_incluye_los_niveles_y_no_se_guarda_en_cache(): void
    {
        $this->inventarios->expects('listarExistencias')->with(3)->andReturn([5 => ['stock' => 0, 'stock_minimo' => 5]]);
        $this->inventarios->expects('listarAlertas')->andReturn([$this->alerta()]);

        $respuesta = $this->getJson('/admin/inventario/estado?sede=3')
            ->assertOk()
            ->assertJsonPath('productos.0', [
                'id_producto' => 5, 'stock' => 0, 'stock_minimo' => 5, 'etiqueta' => 'Agotado', 'clase' => 'etiqueta-peligro',
            ])
            ->assertJsonPath('alertas.0.etiqueta', 'Bajo');

        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
    }

    public function test_a03_muestra_el_stock_esperado_y_no_se_actualiza_sola(): void
    {
        $this->simularFila(9);

        $this->get('/admin/productos/5/editar?sede=3')
            ->assertOk()
            ->assertSee('name="stock_esperado" value="9"', false)
            ->assertDontSee('data-estado-url', false)
            ->assertDontSee('inventario-admin.js', false);
    }

    public function test_registra_un_movimiento_con_el_usuario_de_la_sesion(): void
    {
        $this->inventarios->expects('registrarMovimiento')->twice()
            ->with(3, 5, TipoMovimientoInventario::Merma, 3, 'Fruta malograda', self::CLAVE, 1)
            ->andReturn($this->movimiento(nuevo: true), $this->movimiento(nuevo: false));

        $datos = self::MOVIMIENTO + ['id_usuario' => 99];
        $this->post('/admin/inventario/3/5/movimientos', $datos)
            ->assertRedirect(route('admin.productos.edit', ['idProducto' => 5, 'sede' => 3]).'#stock')
            ->assertSessionHas('success', 'Se registró el movimiento.');
        $this->post('/admin/inventario/3/5/movimientos', $datos)
            ->assertSessionHas('success', 'Este cambio ya estaba registrado; no se aplicó otra vez.');
    }

    public function test_si_falta_stock_para_la_merma_se_conserva_lo_escrito(): void
    {
        $this->simularFila(1);
        $this->inventarios->expects('registrarMovimiento')->andThrow(new StockInsuficienteException([
            ['id_producto' => 5, 'nombre' => 'Jugo', 'solicitado' => 3, 'disponible' => 1, 'motivo' => 'stock_insuficiente'],
        ]));

        $this->followingRedirects()
            ->post('/admin/inventario/3/5/movimientos', self::MOVIMIENTO)
            ->assertSee('No hay stock suficiente')
            ->assertSee('value="Fruta malograda"', false)
            ->assertSee('name="clave_operacion" value="'.self::CLAVE.'"', false);
    }

    public function test_un_conteo_desactualizado_no_conserva_los_numeros(): void
    {
        $this->simularFila(8);
        $this->inventarios->expects('registrarConteo')
            ->with(3, 5, 7, 9, 'Conteo del día', self::CLAVE, 1)
            ->andThrow(new InventarioDesactualizadoException(8));

        $this->from('/admin/productos/5/editar?sede=3')
            ->followingRedirects()
            ->post('/admin/inventario/3/5/conteos', self::CONTEO)
            ->assertSee('El stock cambió y ahora es 8.')
            ->assertSee('name="stock_esperado" value="8"', false)
            ->assertDontSee('value="7"', false)
            ->assertDontSee(self::CLAVE);
    }

    public function test_un_error_de_validacion_conserva_juntos_el_conteo_y_el_stock_mostrado(): void
    {
        // El stock ya bajó a 8. Si el formulario mostrara 8, se aceptaría un conteo antiguo.
        $this->simularFila(8);
        $this->inventarios->shouldNotReceive('registrarConteo');

        $this->followingRedirects()
            ->post('/admin/inventario/3/5/conteos', ['motivo' => ''] + self::CONTEO)
            ->assertSee('name="stock_esperado" value="9"', false)
            ->assertSee('value="7"', false)
            ->assertSee('name="clave_operacion" value="'.self::CLAVE.'"', false);
    }

    /** @param array<string, mixed> $datos */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos_en_su_propio_formulario(
        string $metodo,
        string $ruta,
        string $bolsa,
        array $datos,
        string $campo,
    ): void {
        foreach (['registrarMovimiento', 'registrarConteo', 'actualizarMinimo'] as $operacion) {
            $this->inventarios->shouldNotReceive($operacion);
        }

        $this->call($metodo, "/admin/inventario/3/5/{$ruta}", $datos)
            ->assertRedirect(route('admin.productos.edit', ['idProducto' => 5, 'sede' => 3]).'#stock')
            ->assertSessionHasErrorsIn($bolsa, [$campo]);
    }

    /** @return array<string, array{string, string, string, array<string, mixed>, string}> */
    public static function datosInvalidos(): array
    {
        $movimiento = fn (string $campo, mixed $valor) => ['POST', 'movimientos', 'movimiento', [$campo => $valor] + self::MOVIMIENTO, $campo];
        $conteo = fn (string $campo, mixed $valor) => ['POST', 'conteos', 'conteo', [$campo => $valor] + self::CONTEO, $campo];

        return [
            'venta a mano' => $movimiento('tipo', 'venta'),
            'ajuste sin conteo' => $movimiento('tipo', 'ajuste'),
            'cero unidades' => $movimiento('unidades', '0'),
            'decimales' => $movimiento('unidades', '1.5'),
            'motivo corto' => $movimiento('motivo', '  ab  '),
            'clave inválida' => $movimiento('clave_operacion', 'abc'),
            'conteo negativo' => $conteo('stock_contado', '-1'),
            'sin stock esperado' => $conteo('stock_esperado', ''),
            'conteo enorme' => $conteo('stock_contado', '2147483648'),
            'mínimo negativo' => ['PATCH', 'minimo', 'minimo', ['stock_minimo' => '-1'], 'stock_minimo'],
        ];
    }

    public function test_guarda_el_minimo(): void
    {
        $this->inventarios->expects('actualizarMinimo')->with(3, 5, 0, 1);

        $this->patch('/admin/inventario/3/5/minimo', ['stock_minimo' => '0', 'stock' => '100'])
            ->assertSessionHas('success');
    }

    private function simularFila(int $stock): void
    {
        $this->inventarios->allows('buscar')->with(3, 5)
            ->andReturn((new Inventario)->forceFill(['stock' => $stock, 'stock_minimo' => 5]));
    }

    private function movimiento(bool $nuevo): MovimientoInventario
    {
        $movimiento = new MovimientoInventario;
        $movimiento->wasRecentlyCreated = $nuevo;

        return $movimiento;
    }

    /** @return array{id_sede:int,sede:string,id_producto:int,nombre:string,stock:int,stock_minimo:int} */
    private function alerta(): array
    {
        return ['id_sede' => 3, 'sede' => 'Sede Centro', 'id_producto' => 5, 'nombre' => 'Jugo <b>', 'stock' => 2, 'stock_minimo' => 5];
    }
}
