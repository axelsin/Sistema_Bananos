<?php

namespace Tests\Feature\Facturacion;

use App\DAO\Contracts\PagoDAO;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pedido;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class PagoClienteTest extends TestCase
{
    use CreaPagosEnMemoria;
    use CreaUsuariosEnMemoria;

    private const RUTA = '/pedidos/5/pago';

    private MockInterface $pagos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pagos = $this->mock(PagoDAO::class);
    }

    public function test_muestra_el_formulario_con_los_avisos_y_el_igv_incluido(): void
    {
        $this->simular($this->pedidoEnMemoria());

        $this->entrar()->get(self::RUTA)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Proyecto académico: no realices pagos reales')
            ->assertSee('QR de cobro no configurado')
            ->assertSeeInOrder(['S/ 29.00', 'IGV incluido', 'S/ 4.42'])
            ->assertSeeInOrder(['Efectivo en caja', 'Tarjeta en caja', 'Yape', 'Plin'])
            ->assertDontSee('Transferencia')
            ->assertDontSee('type="file"', false);
    }

    public function test_domicilio_solo_ofrece_yape_y_plin(): void
    {
        $this->simular($this->pedidoEnMemoria(['tipo_entrega' => TipoEntrega::Domicilio]));

        $this->entrar()->get(self::RUTA)
            ->assertSee('value="yape"', false)
            ->assertSee('value="plin"', false)
            ->assertDontSee('value="efectivo"', false)
            ->assertDontSee('value="tarjeta"', false);
    }

    public function test_avisa_si_falta_stock_pero_permite_registrar_un_pago_ya_hecho(): void
    {
        $this->simular($this->pedidoEnMemoria(), [[
            'id_producto' => 1, 'nombre' => 'Jugo surtido', 'solicitado' => 2, 'disponible' => 1, 'motivo' => 'stock_insuficiente',
        ]]);

        $this->entrar()->get(self::RUTA)
            ->assertSeeInOrder(['No pagues todavía', 'no alcanza el stock de Jugo surtido', '<form', 'value="yape"'], false);
    }

    public function test_una_billetera_en_revision_no_muestra_el_formulario(): void
    {
        $this->simular($this->pedidoEnMemoria(pago: $this->pagoEnMemoria(MedioPago::Yape)));

        $this->entrar()->get(self::RUTA)
            ->assertSee('En revisión')
            ->assertSee('OP12345')
            ->assertDontSee('name="medio"', false);
    }

    public function test_un_pago_rechazado_muestra_el_motivo_y_el_formulario(): void
    {
        $this->simular($this->pedidoEnMemoria(pago: $this->pagoEnMemoria(
            MedioPago::Yape, EstadoPago::Rechazado, ['motivo_rechazo' => 'La operación no existe <b>'],
        )));

        $this->entrar()->get(self::RUTA)
            ->assertSee('La operación no existe <b>')
            ->assertSee('name="medio"', false);
    }

    public function test_un_pedido_cancelado_no_muestra_el_formulario(): void
    {
        foreach ([null, MedioPago::Efectivo, MedioPago::Tarjeta] as $medio) {
            $this->simular($this->pedidoEnMemoria(
                ['estado' => EstadoPedido::Cancelado],
                $medio === null ? null : $this->pagoEnMemoria($medio),
            ));

            $this->entrar()->get(self::RUTA)
                ->assertOk()
                ->assertSeeInOrder(['Estado del pago', 'Pedido cancelado', 'ya no está pendiente de pago'])
                ->assertDontSee('name="medio"', false)
                ->assertDontSee('Paga S/');
        }
    }

    public function test_un_pedido_pagado_lleva_al_comprobante(): void
    {
        $pedido = $this->pedidoEnMemoria(['estado' => EstadoPedido::Recibido]);
        $this->simular($pedido->setRelation('comprobante', $this->comprobanteEnMemoria()));

        $this->entrar()->get(self::RUTA)->assertRedirect(route('comprobantes.mostrar', 5));
    }

    public function test_el_estado_cambia_la_version_y_no_muestra_datos_del_pago(): void
    {
        $this->simular($this->pedidoEnMemoria(pago: $this->pagoEnMemoria(MedioPago::Yape)));

        $this->entrar()->getJson(self::RUTA.'/estado')
            ->assertOk()
            ->assertExactJson(['etiqueta' => 'Pendiente', 'version' => 'pendiente_pago-pendiente-1']);
    }

    public function test_un_pedido_ajeno_no_existe(): void
    {
        $this->pagos->shouldReceive('buscarPedidoDeCliente')->with(5, 1)->twice()->andReturnNull();

        $this->entrar()->get(self::RUTA)->assertNotFound();
        $this->entrar()->getJson(self::RUTA.'/estado')->assertNotFound();
    }

    public function test_solo_entran_los_clientes(): void
    {
        $this->get(self::RUTA)->assertRedirect(route('login'));

        foreach (array_filter(RolUsuario::cases(), fn (RolUsuario $rol) => $rol->esPersonal()) as $rol) {
            $this->actingAs($this->usuarioEnMemoria($rol));
            $this->get(self::RUTA)->assertForbidden();
            $this->post(self::RUTA)->assertForbidden();
            $this->getJson(self::RUTA.'/estado')->assertForbidden();
        }
    }

    public function test_registra_solo_los_datos_validados_y_normalizados(): void
    {
        $this->pagos->shouldReceive('registrar')->once()->with(5, 1, [
            'medio' => 'yape', 'referencia' => 'OP-12345',
            'tipo_comprobante' => 'factura', 'doc_cliente' => '20000000001', 'razon_social' => 'Empresa de prueba',
        ])->andReturn($this->pagoEnMemoria(MedioPago::Yape));

        $this->entrar()->post(self::RUTA, [
            'medio' => 'yape', 'referencia' => ' op-12 345 ', 'tipo_comprobante' => 'factura',
            'doc_cliente' => '2000 0000 001', 'razon_social' => '  Empresa   de prueba ',
            'monto' => '0.01', 'estado' => 'verificado', 'intento' => 99,
        ])->assertRedirect(route('pagos.mostrar', 5))->assertSessionHas('success');
    }

    public function test_con_efectivo_se_ignora_la_referencia_y_con_boleta_la_razon_social(): void
    {
        $this->pagos->shouldReceive('registrar')->once()
            ->with(5, 1, ['medio' => 'efectivo', 'tipo_comprobante' => 'boleta', 'doc_cliente' => null])
            ->andReturn($this->pagoEnMemoria(MedioPago::Efectivo));

        $this->entrar()->post(self::RUTA, [
            'medio' => 'efectivo', 'referencia' => '4111111111111111', 'tipo_comprobante' => 'boleta',
            'doc_cliente' => '', 'razon_social' => 'No se guarda',
        ])->assertSessionHasNoErrors();
    }

    /** @param array<string, mixed> $datos */
    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos_y_no_los_guarda_en_la_sesion(array $datos, string $campo): void
    {
        $this->pagos->shouldNotReceive('registrar');

        $this->entrar()->from(self::RUTA)->post(self::RUTA, $datos + [
            'medio' => 'yape', 'referencia' => 'OP12345', 'tipo_comprobante' => 'boleta',
            'numero_tarjeta' => '4111111111111111',
        ])->assertRedirect(self::RUTA)->assertSessionHasErrors($campo);

        $this->assertSame([], array_diff(array_keys(session('_old_input')), ['medio', 'tipo_comprobante']));
        $this->assertStringNotContainsString('4111', json_encode(session()->all(), JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function datosInvalidos(): array
    {
        $factura = ['tipo_comprobante' => 'factura', 'doc_cliente' => '20000000001', 'razon_social' => 'Empresa'];

        return [
            'transferencia' => [['medio' => 'transferencia'], 'medio'],
            'medio como lista' => [['medio' => ['yape']], 'medio'],
            'sin referencia' => [['referencia' => ''], 'referencia'],
            'referencia como lista' => [['referencia' => ['OP12345']], 'referencia'],
            'número de tarjeta' => [['referencia' => '4111-1111-1111-1111'], 'referencia'],
            'texto que no es UTF-8' => [['referencia' => "OP\xff1234"], 'referencia'],
            'DNI corto' => [['doc_cliente' => '1234567'], 'doc_cliente'],
            'RUC en boleta' => [['doc_cliente' => '20000000001'], 'doc_cliente'],
            'RUC con mal dígito' => [['doc_cliente' => '20000000002'] + $factura, 'doc_cliente'],
            'factura sin RUC' => [['doc_cliente' => ''] + $factura, 'doc_cliente'],
            'factura sin razón social' => [['razon_social' => ''] + $factura, 'razon_social'],
            'tarjeta en la razón social' => [['razon_social' => 'Ana 4111 1111 1111 1111'] + $factura, 'razon_social'],
            'razón social larga' => [['razon_social' => str_repeat('a', 151)] + $factura, 'razon_social'],
        ];
    }

    public function test_una_regla_incumplida_se_muestra_sin_guardar_los_datos(): void
    {
        $this->pagos->shouldReceive('registrar')->once()->andThrow(new ReglaNegocioException('El pago está en revisión.'));

        $this->entrar()->from(self::RUTA)->post(self::RUTA, [
            'medio' => 'yape', 'referencia' => 'OP12345', 'tipo_comprobante' => 'boleta',
        ])->assertRedirect(self::RUTA)->assertSessionHas('error', 'El pago está en revisión.');

        $this->assertNull(session('_old_input'));
    }

    private function entrar(): static
    {
        return $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente));
    }

    /** @param list<array<string, mixed>> $faltantes */
    private function simular(Pedido $pedido, array $faltantes = []): void
    {
        $this->pagos->shouldReceive('buscarPedidoDeCliente')->once()->with(5, 1)->andReturn($pedido);
        $this->pagos->shouldReceive('consultarFaltantes')->andReturn($faltantes);
    }
}
