<?php

namespace Tests\Feature\Datos;

use App\DAO\Contracts\DireccionDAO;
use App\Enums\EstadoPago;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoComprobante;
use App\Models\Adicion;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\SerieComprobante;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class PagoInventarioTest extends DatabaseTestCase
{
    use CreaDatos;

    public function test_el_monto_del_pago_debe_ser_el_total_del_pedido(): void
    {
        $pedido = $this->crearPedidoConLinea();

        $this->assertBaseRechaza('no coincide', fn () => $this->crearPago($pedido, datos: ['monto' => '1.00']));
    }

    public function test_un_pago_de_billetera_indica_yape_o_plin(): void
    {
        $pedido = $this->crearPedidoConLinea();

        $this->assertBaseRechaza('Yape o con Plin', fn () => $this->crearPago($pedido, datos: ['billetera' => null]));
        $this->assertBaseRechaza('ck_pago_billetera', fn () => $this->crearPago($pedido, datos: ['metodo' => MetodoPago::Tarjeta]));
    }

    public function test_se_puede_rechazar_una_tarjeta_sin_referencia_pero_no_verificarla(): void
    {
        $pago = $this->crearPago($this->crearPedidoConLinea(), datos: [
            'metodo' => MetodoPago::Tarjeta, 'billetera' => null, 'referencia' => null,
        ]);

        $this->assertBaseRechaza('ck_pago_referencia', function () use ($pago) {
            $verificado = $pago->fresh();
            $verificado->estado = EstadoPago::Verificado;
            $verificado->save();
        });

        $pago->estado = EstadoPago::Rechazado;
        $pago->save();
        $this->assertNotNull($pago->refresh()->fecha_verificacion);

        // Al corregirlo, se borra la revisión anterior.
        $pago->estado = EstadoPago::Pendiente;
        $pago->save();
        $this->assertNull($pago->refresh()->fecha_verificacion);
    }

    public function test_una_operacion_de_billetera_solo_confirma_un_pago(): void
    {
        $datos = ['referencia' => 'OP12345'];
        $this->crearPago($this->crearPedidoConLinea(), EstadoPago::Verificado, $datos);

        // Mientras está pendiente se acepta, para no bloquear a un cliente que sí pagó.
        $repetido = $this->crearPago($this->crearPedidoConLinea(), EstadoPago::Pendiente, $datos);

        $this->assertBaseRechaza('ux_pago_billetera_referencia', function () use ($repetido) {
            $repetido->estado = EstadoPago::Verificado;
            $repetido->save();
        });
    }

    public function test_una_factura_necesita_documento_y_razon_social(): void
    {
        $pedido = $this->crearPedidoConLinea();

        $this->assertBaseRechaza('ck_pago_factura', fn () => $this->crearPago($pedido, datos: [
            'tipo_comprobante' => TipoComprobante::Factura,
        ]));
    }

    public function test_el_stock_no_puede_ser_negativo_ni_repetirse_por_sede(): void
    {
        $sede = $this->crearSede();
        $producto = $this->crearProducto();
        $crear = function (int $stock) use ($sede, $producto) {
            $fila = new Inventario;
            $fila->id_sede = $sede->id_sede;
            $fila->id_producto = $producto->id_producto;
            $fila->stock = $stock;
            $fila->save();
        };

        $this->assertBaseRechaza('ck_inventario_stock', fn () => $crear(-1));
        $crear(0);
        $this->assertBaseRechaza('uq_inventario_sede_producto', fn () => $crear(1));
    }

    public function test_un_usuario_no_accede_a_direcciones_ajenas_y_solo_tiene_una_principal(): void
    {
        $dao = $this->app->make(DireccionDAO::class);
        $dueno = $this->crearUsuario();
        $otro = $this->crearUsuario();

        $primera = $dao->crear($dueno->id_usuario, ['direccion' => 'Calle 1'], true);
        $segunda = $dao->crear($dueno->id_usuario, ['direccion' => 'Calle 2'], true);

        $this->assertNull($dao->buscarDeUsuario($primera->id_direccion, $otro->id_usuario));
        $this->assertFalse($primera->refresh()->principal);
        $this->assertTrue($segunda->principal);
    }

    public function test_los_datos_iniciales_no_se_duplican_ni_cambian_lo_existente(): void
    {
        $this->seed(DatabaseSeeder::class);
        Producto::where('nombre', 'Jugo surtido')->update(['precio' => '99.00']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(7, Sede::count());
        $this->assertSame(5, Sede::where('distrito', 'Lurigancho-Chosica')->count());
        $this->assertSame(6, Producto::count());
        $this->assertSame(3, Adicion::count());
        $this->assertSame('99.00', Producto::where('nombre', 'Jugo surtido')->value('precio'));
        $this->assertSame(
            ['DB01', 'DB02', 'DB03', 'DB04', 'DB05', 'DB06', 'DB07', 'DF01', 'DF02', 'DF03', 'DF04', 'DF05', 'DF06', 'DF07'],
            SerieComprobante::orderBy('serie')->pluck('serie')->all(),
        );
    }

    public function test_los_usuarios_demo_tienen_sede_solo_si_su_rol_la_necesita(): void
    {
        config(['bananos.demo_password' => 'clave-de-prueba']);

        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(count(RolUsuario::cases()), Usuario::count());
        foreach (Usuario::all() as $usuario) {
            $this->assertSame($usuario->rol->requiereSede(), $usuario->id_sede !== null);
        }
    }
}
