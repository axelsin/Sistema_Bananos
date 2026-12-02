<?php

namespace Tests\Feature\Cliente;

use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\DireccionDAO;
use App\Enums\EstadoPedido;
use App\Enums\TipoEntrega;
use App\Exceptions\Cliente\CarritoException;
use App\Exceptions\Cliente\SedeNoValidaException;
use App\Exceptions\ReglaNegocioException;
use App\Models\Adicion;
use App\Models\Carrito;
use App\Models\DetalleCarrito;
use App\Models\Direccion;
use App\Models\Inventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

/** RF-02 a RF-04. Usan una sola conexión: no prueban peticiones simultáneas. */
#[Group('postgres')]
class CarritoBaseDatosTest extends DatabaseTestCase
{
    use CompletaRutas;
    use CreaDatos;

    private CarritoDAO $carritos;

    private Usuario $cliente;

    private Sede $sede;

    private Producto $producto;

    private Adicion $miel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->completarRutas();
        $this->carritos = $this->app->make(CarritoDAO::class);
        $this->cliente = $this->crearUsuario();
        $this->sede = $this->crearSede(['tarifa_envio' => '4.50']);
        $this->producto = $this->crearProducto('8.00', ['permite_azucar' => true, 'permite_adiciones' => true]);
        $this->miel = Adicion::create(['nombre' => 'Miel de prueba', 'precio' => '1.50'])->refresh();
        $this->cargarStock($this->sede, $this->producto, 50);
    }

    public function test_elegir_sede_conserva_un_solo_carrito_activo_y_sus_lineas(): void
    {
        $carrito = $this->elegirSede();
        $this->agregar(2);
        $otra = $this->crearSede();

        $this->assertSame($carrito->id_carrito, $this->elegirSede($otra)->id_carrito);
        $this->assertSame(1, Carrito::where('id_usuario', $this->cliente->id_usuario)->count());

        // La otra sede no tiene stock: la línea se conserva, pero no se puede confirmar.
        $actual = $this->carritos->buscarActivo($this->cliente->id_usuario);
        $this->assertSame($otra->id_sede, $actual->id_sede);
        $resumen = $this->carritos->resumir($actual);
        $this->assertCount(1, $resumen->lineas);
        $this->assertFalse($resumen->puedeConfirmarse());

        $inactiva = $this->crearSede(['activa' => false]);
        $this->assertRechaza(SedeNoValidaException::class, fn () => $this->elegirSede($inactiva));
    }

    public function test_junta_las_lineas_iguales_y_separa_las_distintas(): void
    {
        $this->elegirSede();
        $primera = $this->agregar(2, ['adiciones' => [$this->miel->id_adicion], 'observacion' => 'Sin hielo']);
        $igual = $this->agregar(3, ['adiciones' => [(string) $this->miel->id_adicion], 'observacion' => ' SIN  hielo ']);
        $distinta = $this->agregar(1, ['nivel_azucar' => 'extra']);

        $this->assertSame($primera->id_detalle_carrito, $igual->id_detalle_carrito);
        $this->assertSame(5, $igual->cantidad);
        $this->assertSame([$this->miel->id_adicion], $igual->adiciones()->pluck('adicion.id_adicion')->all());
        $this->assertNotSame($primera->id_detalle_carrito, $distinta->id_detalle_carrito);
    }

    public function test_al_juntar_lineas_no_pasa_de_20(): void
    {
        $this->elegirSede();
        $linea = $this->agregar(15);

        $this->assertRechaza(CarritoException::class, fn () => $this->agregar(6));
        $this->assertSame(15, $linea->refresh()->cantidad);
        $this->assertSame(20, $this->agregar(5)->cantidad);
    }

    public function test_el_stock_se_revisa_con_la_suma_de_las_lineas(): void
    {
        Inventario::where('id_sede', $this->sede->id_sede)->update(['stock' => 5]);
        $this->elegirSede();
        $this->agregar(3);
        $otra = $this->agregar(2, ['nivel_azucar' => 'extra']);

        $this->assertRechaza(CarritoException::class, fn () => $this->agregar(1));
        $this->assertRechaza(
            CarritoException::class,
            fn () => $this->carritos->actualizarCantidad($this->cliente->id_usuario, $otra->id_detalle_carrito, 3),
        );
        $this->assertSame(2, $otra->refresh()->cantidad);
        $this->assertSame(1, $this->carritos
            ->actualizarCantidad($this->cliente->id_usuario, $otra->id_detalle_carrito, 1)->cantidad);
    }

    public function test_rechaza_sede_cambiada_opciones_y_adiciones_no_validas(): void
    {
        $this->assertRechaza(SedeNoValidaException::class, fn () => $this->agregar(1));

        $this->elegirSede();
        $this->assertRechaza(SedeNoValidaException::class, fn () => $this->agregar(1, ['id_sede' => $this->crearSede()->id_sede]));
        $this->assertRechaza(CarritoException::class, fn () => $this->agregar(1, ['nivel_azucar' => null]));
        $this->assertRechaza(CarritoException::class, fn () => $this->agregar(1, ['tipo_leche' => 'entera']));

        $this->miel->update(['activa' => false]);
        $this->assertRechaza(CarritoException::class, fn () => $this->agregar(1, ['adiciones' => [$this->miel->id_adicion]]));
        $this->assertSame(0, DetalleCarrito::count());
    }

    public function test_no_cambia_la_linea_de_otro_cliente(): void
    {
        $this->elegirSede();
        $linea = $this->agregar(2);
        $otro = $this->crearUsuario();
        $this->carritos->elegirSede($otro->id_usuario, $this->sede->id_sede);
        $uri = "/carrito/items/{$linea->id_detalle_carrito}";

        $this->actingAs($otro)->put($uri, ['cantidad' => 1])->assertNotFound();
        $this->delete($uri)->assertNotFound();
        $this->assertSame(2, $linea->refresh()->cantidad);

        $this->actingAs($this->cliente)->delete($uri)->assertRedirect(route('cliente.carrito.index'));
        $this->assertSame(0, DetalleCarrito::count());
    }

    public function test_no_usa_el_carrito_ni_la_direccion_de_otro_cliente(): void
    {
        $carrito = $this->elegirSede();
        $this->agregar(1);
        $otro = $this->crearUsuario();
        $ajena = $this->app->make(DireccionDAO::class)->crear($otro->id_usuario, ['direccion' => 'Calle ajena 1']);

        $this->assertRechaza(ModelNotFoundException::class, fn () => $this->confirmar($carrito, usuario: $otro));
        $this->assertRechaza(ModelNotFoundException::class, fn () => $this->confirmar($carrito, [
            'tipo_entrega' => 'domicilio', 'id_direccion' => $ajena->id_direccion,
        ]));
        $this->assertSame(0, Pedido::count());
        $this->assertTrue($carrito->refresh()->activo);
    }

    public function test_el_total_incluye_las_adiciones_y_el_envio(): void
    {
        $carrito = $this->elegirSede();
        $this->agregar(2, ['adiciones' => [$this->miel->id_adicion], 'precio' => '0.01']);
        $this->agregar(1);
        $subtotal = $this->carritos->resumir($this->carritos->buscarActivo($this->cliente->id_usuario))->subtotal;

        $pedido = $this->confirmar($carrito, [
            'tipo_entrega' => 'domicilio',
            'costo_envio' => '0.00',
            'nueva_direccion' => ['direccion' => 'Calle 1', 'distrito' => 'Lince', 'referencia' => 'Puerta azul'],
        ]);

        $this->assertSame('27.00', $subtotal);
        $this->assertSame(['27.00', '4.50', '31.50'], [$pedido->subtotal, $pedido->costo_envio, $pedido->total]);
        $this->assertSame(EstadoPedido::PendientePago, $pedido->estado);
        $this->assertSame(TipoEntrega::Domicilio, $pedido->tipo_entrega);
        $this->assertSame($this->sede->id_sede, $pedido->id_sede);
        $this->assertSame('Calle 1, Lince, Ref.: Puerta azul', $pedido->direccion_entrega);
        $this->assertSame($this->cliente->id_usuario, Direccion::findOrFail($pedido->id_direccion)->id_usuario);
        $this->assertFalse($carrito->refresh()->activo);

        // Confirmar no crea el pago ni reserva stock.
        $this->assertSame(0, Pago::count());
        $this->assertSame(50, Inventario::where('id_sede', $this->sede->id_sede)->value('stock'));
    }

    public function test_confirmar_dos_veces_devuelve_el_mismo_pedido(): void
    {
        $carrito = $this->elegirSede();
        $this->agregar(1);
        $pedido = $this->confirmar($carrito);

        // Nada de esto debe impedir que se repita la confirmación.
        $this->sede->update(['activa' => false]);
        $this->producto->update(['disponible' => false]);
        $repetido = $this->confirmar($carrito, ['id_sede' => $this->crearSede()->id_sede]);

        $this->assertSame($pedido->id_pedido, $repetido->id_pedido);
        $this->assertSame(1, Pedido::count());
        $this->assertSame(1, $pedido->detalles()->count());
    }

    public function test_repetir_el_envio_del_formulario_lleva_al_mismo_pedido(): void
    {
        $carrito = $this->elegirSede();
        $this->agregar(1);
        $datos = [
            'id_carrito' => $carrito->id_carrito, 'id_sede' => $this->sede->id_sede,
            'tipo_entrega' => 'domicilio', 'nueva_direccion' => ['direccion' => 'Calle 1'],
        ];
        $this->actingAs($this->cliente);

        $this->post('/checkout', $datos);
        $destino = route('pagos.mostrar', ['idPedido' => Pedido::sole()->id_pedido]);
        $this->post('/checkout', $datos)->assertRedirect($destino);

        $this->assertSame(1, Pedido::count());
        $this->assertSame(1, Direccion::count());
    }

    public function test_si_el_total_es_cero_se_deshace_todo(): void
    {
        $gratis = $this->crearProducto('0.00');
        $this->cargarStock($this->sede, $gratis, 5);
        $this->sede->update(['tarifa_envio' => '0.00']);
        $carrito = $this->elegirSede();
        $this->agregar(1, ['id_producto' => $gratis->id_producto, 'nivel_azucar' => null]);

        $this->assertRechaza(CarritoException::class, fn () => $this->confirmar($carrito, [
            'tipo_entrega' => 'domicilio', 'nueva_direccion' => ['direccion' => 'Calle 1'],
        ]));

        $this->assertSame([0, 0], [Pedido::count(), Direccion::count()]);
        $this->assertTrue($carrito->refresh()->activo);
        $this->assertSame(1, $carrito->detalles()->count());
    }

    public function test_informa_todos_los_problemas_juntos(): void
    {
        $carrito = $this->elegirSede();
        $this->assertRechaza(CarritoException::class, fn () => $this->confirmar($carrito));

        $this->agregar(2, ['adiciones' => [$this->miel->id_adicion]]);
        $this->agregar(2, ['nivel_azucar' => 'extra']);
        Inventario::where('id_sede', $this->sede->id_sede)->update(['stock' => 3]);
        $this->miel->update(['activa' => false]);
        $this->producto->update(['permite_azucar' => false]);

        $error = $this->assertRechaza(
            CarritoException::class,
            fn () => $this->confirmar($carrito, ['id_sede' => $this->crearSede()->id_sede]),
        );

        $this->assertEqualsCanonicalizing([
            SedeNoValidaException::cambiada()->getMessage(),
            "{$this->producto->nombre} no permite elegir el nivel de azúcar.",
            'La adición Miel de prueba ya no está disponible.',
            "De {$this->producto->nombre} solo quedan 3 y pides 4.",
        ], $error->problemas);
        $this->assertSame(0, Pedido::count());
    }

    private function elegirSede(?Sede $sede = null): Carrito
    {
        return $this->carritos->elegirSede($this->cliente->id_usuario, ($sede ?? $this->sede)->id_sede);
    }

    /** @param array<string, mixed> $datos */
    private function agregar(int $cantidad, array $datos = []): DetalleCarrito
    {
        return $this->carritos->agregar($this->cliente->id_usuario, $datos + [
            'id_sede' => $this->sede->id_sede,
            'id_producto' => $this->producto->id_producto,
            'cantidad' => $cantidad,
            'nivel_azucar' => 'poca',
        ]);
    }

    /** @param array<string, mixed> $datos */
    private function confirmar(Carrito $carrito, array $datos = [], ?Usuario $usuario = null): Pedido
    {
        return $this->carritos->confirmar(($usuario ?? $this->cliente)->id_usuario, $carrito->id_carrito, $datos + [
            'id_sede' => $this->sede->id_sede,
            'tipo_entrega' => 'recojo',
        ]);
    }

    private function cargarStock(Sede $sede, Producto $producto, int $stock): void
    {
        (new Inventario)->forceFill([
            'id_sede' => $sede->id_sede, 'id_producto' => $producto->id_producto, 'stock' => $stock,
        ])->save();
    }

    /**
     * @template T of ReglaNegocioException|ModelNotFoundException
     *
     * @param  class-string<T>  $clase
     * @return T
     */
    private function assertRechaza(string $clase, Closure $operacion): ReglaNegocioException|ModelNotFoundException
    {
        try {
            $operacion();
        } catch (ReglaNegocioException|ModelNotFoundException $error) {
            $this->assertInstanceOf($clase, $error);

            return $error;
        }

        $this->fail("La operación debió fallar con {$clase}.");
    }
}
