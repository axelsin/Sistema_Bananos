<?php

namespace Tests\Unit\Facturacion;

use App\DAO\Contracts\ComprobanteDAO;
use App\DAO\Contracts\PagoDAO;
use App\Enums\Billetera;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Exceptions\ReglaNegocioException;
use App\Http\Requests\Facturacion\Reglas\Ruc;
use App\Http\Requests\Facturacion\Reglas\SinNumeroDeTarjeta;
use App\Models\Comprobante;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class ReglasPagoTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    public function test_cada_medio_se_guarda_como_metodo_y_billetera(): void
    {
        foreach (MedioPago::cases() as $medio) {
            $this->assertSame($medio, MedioPago::desde($medio->metodo(), $medio->billetera()));
        }

        $this->assertSame(MedioPago::Plin, MedioPago::desde(MetodoPago::BilleteraDigital, Billetera::Plin));
        $this->assertNull(MedioPago::desde(MetodoPago::Transferencia, null));
        $this->assertNull(MedioPago::desde(MetodoPago::BilleteraDigital, null));
    }

    public function test_domicilio_solo_acepta_yape_o_plin(): void
    {
        $this->assertSame([MedioPago::Yape, MedioPago::Plin], MedioPago::paraEntrega(TipoEntrega::Domicilio));
        $this->assertSame(MedioPago::cases(), MedioPago::paraEntrega(TipoEntrega::Recojo));
        $this->assertSame(MedioPago::cases(), MedioPago::paraEntrega(TipoEntrega::Local));
    }

    #[DataProvider('rucs')]
    public function test_valida_el_ruc(string $ruc, bool $valido): void
    {
        $this->assertSame($valido, Ruc::esValido($ruc));
    }

    /** @return list<array{string, bool}> */
    public static function rucs(): array
    {
        // Números generados solo para probar el dígito verificador.
        return [
            ['20000000001', true],
            ['20000000002', false],
            ['10000000014', true],
            ['20000000303', true],
            ['20000000061', true],  // suma % 11 = 0: el dígito es 1
            ['20000000010', true],  // suma % 11 = 1: el dígito es 0
            ['30000000001', false],
            ['2000000000', false],
            ['200000000010', false],
            ["20000000001\n", false],
            ['2000000000A', false],
        ];
    }

    #[DataProvider('referencias')]
    public function test_valida_la_referencia_normalizada(string $texto, bool $valida): void
    {
        $this->assertSame($valida, Pago::referenciaValida(Pago::normalizarReferencia($texto)));
    }

    /** @return list<array{string, bool}> */
    public static function referencias(): array
    {
        return [
            [' op-1234 ', true],
            ['123456789012', true],
            ['1234567890123', false],
            ['4111 1111 1111 1111', false],
            ['4111-1111-1111-1111', false],
            ['A4111B1111C1111D1', false],
            ['ABC', false],
            [str_repeat('A', 21), false],
            ['OP_1234', false],
            ['ÑANDU1', false],
        ];
    }

    #[DataProvider('textos')]
    public function test_el_texto_libre_no_puede_llevar_un_numero_de_tarjeta(string $texto, bool $valido): void
    {
        $this->assertSame($valido, Validator::make(['t' => $texto], ['t' => new SinNumeroDeTarjeta])->passes());
    }

    /** @return list<array{string, bool}> */
    public static function textos(): array
    {
        return [
            ['El cliente pagó S/ 29.00 el 30/11/2026 a las 10:30', true],
            ['Comercial Ejemplo 2026 S.A.C.', true],
            ['Operación 123456789012', true],
            ['Tarjeta 4111111111111111', false],
            ['Tarjeta 4111 1111 1111 1111 de Ana', false],
            ['4111-1111-1111-1111', false],
            ['4111.1111.1111.1', false],
            ["4111\u{200B}1111\u{200B}1111\u{200B}1111", false],
            ['1234567890123456789', false],
            ["\xff", false],
        ];
    }

    public function test_caja_solo_atiende_su_sede_y_el_administrador_todas(): void
    {
        $pedido = $this->pedido(idSede: 3, idUsuario: 50);

        $permitidos = fn (Pedido $pedido) => array_values(array_filter(
            RolUsuario::cases(),
            fn (RolUsuario $rol) => Pago::puedeAtenderlo($this->usuarioEnMemoria($rol), $pedido),
        ));

        $this->assertSame([RolUsuario::Caja, RolUsuario::Administrador], $permitidos($pedido));
        $this->assertSame([RolUsuario::Administrador], $permitidos($this->pedido(idSede: 4, idUsuario: 50)));

        // Sin sede nunca significa "todas", ni siquiera con un pedido antiguo sin sede.
        $sinSede = $this->usuarioEnMemoria(RolUsuario::Caja, ['id_sede' => null]);
        $this->assertFalse(Pago::puedeAtenderlo($sinSede, $this->pedido(idSede: null, idUsuario: 50)));
    }

    public function test_el_comprobante_lo_ven_el_dueno_caja_de_la_sede_y_el_administrador(): void
    {
        $pedido = $this->pedido(idSede: 3, idUsuario: 50);
        $puede = fn (RolUsuario $rol, array $datos = []) => Comprobante::puedeVerlo($this->usuarioEnMemoria($rol, $datos), $pedido);

        $this->assertTrue($puede(RolUsuario::Cliente, ['id_usuario' => 50]));
        $this->assertFalse($puede(RolUsuario::Cliente, ['id_usuario' => 51]));
        $this->assertTrue($puede(RolUsuario::Caja));
        $this->assertFalse($puede(RolUsuario::Caja, ['id_sede' => 4]));
        $this->assertFalse($puede(RolUsuario::Cocina));
        $this->assertTrue($puede(RolUsuario::Administrador));
    }

    public function test_solo_la_falta_de_stock_detiene_un_cobro(): void
    {
        $faltante = fn (string $motivo, int $disponible) => [
            'id_producto' => 1, 'nombre' => 'Jugo', 'solicitado' => 2, 'disponible' => $disponible, 'motivo' => $motivo,
        ];
        $desactivados = [$faltante('sede_inactiva', 0), $faltante('producto_no_disponible', 0)];
        $sinStock = $faltante('stock_insuficiente', 1);

        $this->assertSame([], Pago::soloSinStock([]));
        $this->assertSame([], Pago::soloSinStock($desactivados));
        $this->assertSame([$sinStock], Pago::soloSinStock([...$desactivados, $sinStock]));
        $this->assertSame(
            'no alcanza el stock de Jugo (se necesitan 2 y quedan 1)',
            Pago::describirFaltantes([$sinStock]),
        );
    }

    public function test_se_revisa_y_reembolsa_solo_en_los_estados_permitidos(): void
    {
        $permitidos = function (string $regla, MetodoPago $metodo): array {
            $lista = [];
            foreach (EstadoPago::cases() as $estado) {
                foreach (EstadoPedido::cases() as $estadoPedido) {
                    $pago = (new Pago)->forceFill(['estado' => $estado, 'metodo' => $metodo]);
                    if ($pago->{$regla}((new Pedido)->forceFill(['estado' => $estadoPedido]))) {
                        $lista[] = "{$estado->value}/{$estadoPedido->value}";
                    }
                }
            }

            return $lista;
        };

        foreach ([MetodoPago::Efectivo, MetodoPago::Tarjeta, MetodoPago::BilleteraDigital] as $metodo) {
            $this->assertSame(['pendiente/pendiente_pago'], $permitidos('sePuedeRevisar', $metodo));
        }
        $this->assertSame(['verificado/recibido'], $permitidos('sePuedeReembolsar', MetodoPago::Efectivo));
        $this->assertSame(['verificado/recibido'], $permitidos('sePuedeReembolsar', MetodoPago::Tarjeta));
        $this->assertSame(
            ['pendiente/pendiente_pago', 'verificado/recibido'],
            $permitidos('sePuedeReembolsar', MetodoPago::BilleteraDigital),
        );
    }

    public function test_un_pago_de_billetera_en_revision_no_se_cambia(): void
    {
        $puede = function (EstadoPago $estado, MetodoPago $metodo): bool {
            $pago = new Pago;
            $pago->estado = $estado;
            $pago->metodo = $metodo;

            return $pago->sePuedeCambiar();
        };

        $this->assertFalse($puede(EstadoPago::Pendiente, MetodoPago::BilleteraDigital));
        $this->assertTrue($puede(EstadoPago::Pendiente, MetodoPago::Efectivo));
        $this->assertTrue($puede(EstadoPago::Rechazado, MetodoPago::BilleteraDigital));
        $this->assertFalse($puede(EstadoPago::Verificado, MetodoPago::Efectivo));
        $this->assertFalse($puede(EstadoPago::Reembolsado, MetodoPago::Efectivo));
    }

    #[DataProvider('operacionesSinPermiso')]
    public function test_el_dao_rechaza_otros_roles_antes_de_usar_la_base(RolUsuario $rol, string $metodo): void
    {
        $actor = $this->usuarioEnMemoria($rol);
        $dao = app(PagoDAO::class);
        DB::shouldReceive('transaction')->never();

        $this->expectException(AuthorizationException::class);
        match ($metodo) {
            'listar' => $dao->listarParaCaja($actor),
            'cobro' => $dao->registrarCobro(1, 0, ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta'], $actor),
            'confirmar' => $dao->confirmar(1, 1, null, $actor),
            'rechazar' => $dao->rechazar(1, 1, 'No llegó', $actor),
            'reembolsar' => $dao->reembolsar(1, 1, ['motivo' => 'Sin stock'], $actor),
        };
    }

    /** @return iterable<string, array{RolUsuario, string}> */
    public static function operacionesSinPermiso(): iterable
    {
        foreach (['listar', 'cobro', 'confirmar', 'rechazar'] as $metodo) {
            yield "cliente no puede {$metodo}" => [RolUsuario::Cliente, $metodo];
            yield "cocina no puede {$metodo}" => [RolUsuario::Cocina, $metodo];
        }
        yield 'caja no puede reembolsar' => [RolUsuario::Caja, 'reembolsar'];
    }

    public function test_caja_no_puede_registrar_un_cobro_con_billetera(): void
    {
        $this->expectException(ReglaNegocioException::class);

        app(PagoDAO::class)->registrarCobro(1, 0, ['medio' => 'yape', 'tipo_comprobante' => 'boleta'], $this->usuarioEnMemoria(RolUsuario::Caja));
    }

    #[DataProvider('erroresDeLaBase')]
    public function test_convierte_los_errores_de_la_base_sin_guardar_los_datos_del_pago(string $codigo, string $detalle, string $clase, string $mensaje): void
    {
        $pdo = new PDOException("SQLSTATE[{$codigo}]: {$detalle} DETAIL: OPSECRETA99");
        $pdo->errorInfo = [$codigo, 7, $detalle];
        DB::shouldReceive('transaction')->once()->withArgs(fn ($operacion, $intentos) => $intentos === 3)
            ->andThrow(new QueryException('pgsql', 'update pago set referencia = ?', ['OPSECRETA99'], $pdo));

        try {
            app(PagoDAO::class)->confirmar(1, 1, 'OPSECRETA99', $this->usuarioEnMemoria(RolUsuario::Caja));
            $this->fail('Debió lanzar un error.');
        } catch (RuntimeException|ReglaNegocioException $error) {
            $this->assertInstanceOf($clase, $error);
            $this->assertStringContainsString($mensaje, $error->getMessage());
            $this->assertStringNotContainsString('OPSECRETA99', (string) $error);
        }
    }

    /** @return array<string, array{string, string, class-string, string}> */
    public static function erroresDeLaBase(): array
    {
        return [
            'bloqueo' => ['55P03', 'canceling statement due to lock timeout', ReglaNegocioException::class, 'Otro usuario está procesando este pedido. Actualiza e inténtalo de nuevo'],
            'operación repetida' => ['23505', 'duplicate key value violates unique constraint "ux_pago_billetera_referencia"', ReglaNegocioException::class, 'Esta operación ya se usó en otro pago'],
            'otro duplicado' => ['23505', 'duplicate key value violates unique constraint "otra"', RuntimeException::class, 'SQLSTATE 23505, otra'],
            'otro error' => ['23514', 'violates check constraint "ck_pago_referencia"', RuntimeException::class, 'SQLSTATE 23514'],
        ];
    }

    public function test_emitir_y_anular_exigen_una_transaccion(): void
    {
        foreach ([
            fn (ComprobanteDAO $dao) => $dao->emitir(1),
            fn (ComprobanteDAO $dao) => $dao->anularPorPedido(1, 2, 'Motivo'),
        ] as $llamada) {
            try {
                $llamada(app(ComprobanteDAO::class));
            } catch (LogicException $error) {
                $this->assertNotInstanceOf(ReglaNegocioException::class, $error);

                continue;
            }
            $this->fail('Debió exigir una transacción.');
        }
    }

    private function pedido(?int $idSede, int $idUsuario): Pedido
    {
        return (new Pedido)->forceFill(['id_pedido' => 5, 'id_sede' => $idSede, 'id_usuario' => $idUsuario]);
    }
}
