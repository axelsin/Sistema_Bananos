<?php

namespace Tests\Feature\Cliente;

use App\DAO\Contracts\AdicionDAO;
use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\DireccionDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\DTO\ResumenCarrito;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Exceptions\Cliente\CarritoException;
use App\Exceptions\Cliente\SedeNoValidaException;
use App\Models\Carrito;
use App\Models\Categoria;
use App\Models\DetalleCarrito;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Collection;
use Mockery\MockInterface;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** RF-02 a RF-04 con DAO simulados: no usa la base de datos. */
class PantallasTest extends TestCase
{
    use CompletaRutas;
    use CreaCarritoEnMemoria;
    use CreaUsuariosEnMemoria;

    private const RUTAS = [
        ['GET', '/sedes'], ['PUT', '/sede'], ['GET', '/menu'], ['GET', '/menu/5'],
        ['GET', '/carrito'], ['POST', '/carrito/items'], ['PUT', '/carrito/items/1'], ['DELETE', '/carrito/items/1'],
        ['GET', '/checkout'], ['POST', '/checkout'],
    ];

    private MockInterface $carritos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carritos = $this->mock(CarritoDAO::class);
        $this->completarRutas();
    }

    public function test_solo_entran_los_clientes(): void
    {
        foreach (self::RUTAS as [$metodo, $uri]) {
            $this->call($metodo, $uri)->assertRedirect(route('login'));
        }

        foreach (RolUsuario::cases() as $rol) {
            if ($rol === RolUsuario::Cliente) {
                continue;
            }
            $this->actingAs($this->usuarioEnMemoria($rol));
            foreach (self::RUTAS as [$metodo, $uri]) {
                $this->call($metodo, $uri)->assertForbidden();
            }
        }
    }

    public function test_sin_una_sede_activa_envia_al_selector(): void
    {
        $this->entrar();
        $inactiva = $this->sedeEnMemoria(activa: false);

        foreach ([null, $this->carritoEnMemoria(null), $this->carritoEnMemoria($inactiva)] as $carrito) {
            $this->carritos->shouldReceive('buscarActivoConSede')->times(2)->andReturn($carrito);
            $this->carritos->shouldReceive('buscarActivo')->times(2)->andReturn($carrito);
            foreach (['/menu', '/menu/5', '/carrito', '/checkout'] as $uri) {
                $this->get($uri)->assertRedirect(route('cliente.sedes.index'));
            }
        }

        $this->assertSame('La sede Sede 3 no está atendiendo. Elige otra.', session('error'));
    }

    public function test_el_selector_muestra_las_sedes_y_guarda_la_elegida(): void
    {
        $this->entrar();
        $this->conCarrito();
        $this->mock(SedeDAO::class)->shouldReceive('listar')->once()->andReturn(
            new Collection([$this->sedeEnMemoria(3), $this->sedeEnMemoria(4)]),
        );
        $this->carritos->shouldReceive('elegirSede')->once()->with(1, 4)->andReturn(new Carrito);

        $this->get('/sedes')->assertOk()->assertSeeInOrder(['Sede 3', 'Sede actual', 'Sede 4', 'Elegir']);
        $this->put('/sede', ['id_sede' => '4'])->assertRedirect(route('cliente.menu.index'));
    }

    public function test_la_carta_usa_la_sede_del_carrito_y_filtra_por_categoria(): void
    {
        $this->entrar();
        $this->conCarrito();
        $this->mock(ProductoDAO::class)->shouldReceive('menuPorSede')->twice()->with(3)->andReturn(
            new Collection([$this->categoria(1, 'Jugos'), $this->categoria(2, 'Combos')]),
        );

        $this->get('/menu?id_sede=99')->assertOk()
            ->assertSee('id="categoria-1"', false)->assertSee('id="categoria-2"', false)
            ->assertSee('js/disponibilidad-menu.js')
            ->assertSee('data-disponibilidad-url="'.route('sedes.disponibilidad', ['idSede' => 3]).'"', false)
            ->assertSee('data-producto-id="5"', false)
            ->assertSee('href="'.route('cliente.menu.show', ['idProducto' => 5]).'"', false);
        $this->get('/menu?categoria=2')->assertOk()
            ->assertDontSee('id="categoria-1"', false)->assertSee('id="categoria-2"', false);
        $this->get('/menu?categoria=abc')->assertRedirect(route('cliente.menu.index'));
    }

    public function test_un_producto_agotado_no_se_puede_agregar(): void
    {
        $this->entrar();
        $this->conCarrito();
        $this->mock(AdicionDAO::class)->shouldReceive('listarActivas')->andReturn(
            new Collection([$this->adicionEnMemoria(1, '1.50')]),
        );
        $this->mock(ProductoDAO::class)->shouldReceive('buscarParaMenu')->times(3)->andReturn(
            $this->productoEnMemoria(),
            $this->productoEnMemoria(['disponible_en_sede' => false]),
            null,
        );

        $this->get('/menu/5')->assertOk()
            ->assertSee('Agregar al carrito')->assertSee('Adición 1')
            ->assertSee('name="nivel_azucar"', false)->assertDontSee('name="tipo_leche"', false)
            ->assertDontSee('Agotado');
        $this->get('/menu/5')->assertOk()->assertSee('Agotado')->assertDontSee('Agregar al carrito');
        $this->get('/menu/5')->assertNotFound();
    }

    public function test_agregar_no_pasa_los_precios_al_dao(): void
    {
        $this->entrar();
        $datos = ['id_sede' => '3', 'id_producto' => '5', 'cantidad' => '2', 'nivel_azucar' => 'poca'];
        $this->carritos->shouldReceive('agregar')->once()
            ->withArgs(fn (int $idUsuario, array $recibidos) => $idUsuario === 1 && $recibidos == $datos)
            ->andReturn(new DetalleCarrito);

        $this->post('/carrito/items', $datos + ['precio' => '0.01', 'subtotal' => '0.01', 'id_usuario' => '9'])
            ->assertRedirect(route('cliente.carrito.index'));
    }

    public function test_un_cambio_de_sede_se_muestra_como_conflicto(): void
    {
        $this->entrar();
        $datos = ['id_sede' => '3', 'id_producto' => '5', 'cantidad' => '1', 'observacion' => 'Sin hielo'];
        $this->carritos->shouldReceive('agregar')->twice()->andThrow(SedeNoValidaException::cambiada());

        $this->postJson('/carrito/items', $datos)->assertConflict();
        $this->from('/menu/5')->post('/carrito/items', $datos)
            ->assertRedirect('/menu/5')
            ->assertSessionHas('error', SedeNoValidaException::cambiada()->getMessage())
            ->assertSessionHasInput('observacion', 'Sin hielo');
    }

    public function test_cambia_y_quita_una_linea(): void
    {
        $this->entrar();
        $this->carritos->shouldReceive('actualizarCantidad')->once()->with(1, 8, 4)->andReturn(new DetalleCarrito);
        $this->carritos->shouldReceive('quitar')->once()->with(1, 8);

        $this->put('/carrito/items/8', ['cantidad' => '4'])->assertRedirect(route('cliente.carrito.index'));
        $this->delete('/carrito/items/8')->assertRedirect(route('cliente.carrito.index'));
        $this->put('/carrito/items/8', ['cantidad' => '21'])->assertSessionHasErrors('cantidad');
        $this->put('/carrito/items/abc', ['cantidad' => '1'])->assertNotFound();
    }

    public function test_el_carrito_muestra_precios_y_bloquea_si_hay_problemas(): void
    {
        $this->entrar();
        $carrito = $this->conCarrito();
        $faltante = ['id_producto' => 5, 'nombre' => 'Jugo', 'solicitado' => 2, 'disponible' => 0, 'motivo' => 'stock_insuficiente'];
        $this->carritos->shouldReceive('resumir')->times(3)->andReturn(
            ResumenCarrito::crear($carrito, []),
            ResumenCarrito::crear($carrito, [$faltante]),
            ResumenCarrito::crear($carrito, [$faltante]),
        );
        $enlace = 'href="'.route('cliente.checkout.create').'"';

        $this->get('/carrito')->assertOk()
            ->assertSee('S/ 9.60')->assertSee('S/ 19.20')->assertSee('Por definir')
            ->assertSee($enlace, false);
        $this->get('/carrito')->assertOk()
            ->assertSee('Jugo está agotado en esta sede.')
            ->assertDontSee($enlace, false);
        $this->get('/checkout')->assertRedirect(route('cliente.carrito.index'))->assertSessionHas('error');
    }

    public function test_la_confirmacion_muestra_el_total_con_y_sin_envio(): void
    {
        $this->entrar();
        $this->carritos->shouldReceive('resumir')->once()->andReturn(ResumenCarrito::crear($this->conCarrito(), []));
        $this->mock(DireccionDAO::class)->shouldReceive('listarPorUsuario')->once()->with(1)->andReturn(new Collection);

        $this->get('/checkout')->assertOk()
            ->assertSee('name="id_carrito" value="7"', false)
            ->assertSee('S/ 19.20')
            ->assertSee('S/ 23.70');
    }

    public function test_confirmar_funciona_sin_carrito_activo_y_redirige_segun_el_estado(): void
    {
        $this->entrar();
        $this->carritos->shouldNotReceive('buscarActivo');
        $datos = ['id_carrito' => '7', 'id_sede' => '3', 'tipo_entrega' => 'recojo'];
        $this->carritos->shouldReceive('confirmar')->times(3)
            ->withArgs(fn (int $idUsuario, int $idCarrito, array $recibidos) => $idUsuario === 1 && $idCarrito === 7 && $recibidos == $datos)
            ->andReturn(
                $this->pedido(EstadoPedido::PendientePago),
                $this->pedido(EstadoPedido::PendientePago),
                $this->pedido(EstadoPedido::Recibido),
            );

        foreach (['pagos.mostrar', 'pagos.mostrar', 'cliente.pedidos.show'] as $ruta) {
            $this->post('/checkout', $datos + ['total' => '0.01', 'costo_envio' => '0.00'])
                ->assertRedirect(route($ruta, ['idPedido' => 12]));
        }
    }

    public function test_si_no_se_puede_confirmar_muestra_todo_y_conserva_lo_escrito(): void
    {
        $this->entrar();
        $this->carritos->shouldReceive('confirmar')->once()->andThrow(new CarritoException('Primero.', 'Segundo.'));

        $this->from('/checkout')->post('/checkout', [
            'id_carrito' => '7', 'id_sede' => '3', 'tipo_entrega' => 'recojo', 'observaciones' => 'Tocar el timbre',
        ])->assertRedirect('/checkout')
            ->assertSessionHas('error', 'Primero. Segundo.')
            ->assertSessionHasInput('observaciones', 'Tocar el timbre');
    }

    private function entrar(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente));
    }

    /** Carrito en la sede 3 con 2 jugos de S/ 8.10 y una adición de S/ 1.50. */
    private function conCarrito(): Carrito
    {
        $carrito = $this->carritoEnMemoria($this->sedeEnMemoria(), [
            $this->lineaEnMemoria(8, $this->productoEnMemoria(), 2, [$this->adicionEnMemoria(1, '1.50')]),
        ]);
        $this->carritos->shouldReceive('buscarActivo', 'buscarActivoConSede')->with(1)->andReturn($carrito);

        return $carrito;
    }

    private function categoria(int $id, string $nombre): Categoria
    {
        $categoria = (new Categoria)->forceFill(['id_categoria' => $id, 'nombre' => $nombre]);
        $categoria->setRelation('productos', new Collection([
            $this->productoEnMemoria(['id_producto' => $id + 4, 'imagen_url' => null]),
        ]));

        return $categoria;
    }

    private function pedido(EstadoPedido $estado): Pedido
    {
        return (new Pedido)->forceFill(['id_pedido' => 12, 'estado' => $estado]);
    }
}
