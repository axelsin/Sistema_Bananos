<?php

namespace Tests\Unit\Cliente;

use App\Http\Requests\Cliente\ActualizarCantidadRequest;
use App\Http\Requests\Cliente\AgregarAlCarritoRequest;
use App\Http\Requests\Cliente\ConfirmarPedidoRequest;
use App\Http\Requests\Cliente\ElegirSedeRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** No usa la base de datos. */
class SolicitudesTest extends TestCase
{
    private const ITEM = ['id_sede' => '3', 'id_producto' => '5', 'cantidad' => '2'];

    private const PEDIDO = ['id_carrito' => '7', 'id_sede' => '3'];

    public function test_agregar_descarta_los_precios_enviados(): void
    {
        $validos = self::ITEM + [
            'nivel_azucar' => 'poca', 'tipo_leche' => 'entera',
            'adiciones' => ['1', '2'], 'observacion' => 'Sin hielo',
        ];

        $this->assertEquals($validos, $this->validar(AgregarAlCarritoRequest::class, $validos + [
            'precio' => '0.01', 'precio_unitario' => '0.01', 'subtotal' => '0.01', 'id_usuario' => '99',
        ]));
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('itemsInvalidos')]
    public function test_agregar_rechaza_datos_invalidos(string $campo, array $cambios): void
    {
        $this->assertRechaza($campo, AgregarAlCarritoRequest::class, $cambios + self::ITEM);
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function itemsInvalidos(): array
    {
        return [
            'sin sede' => ['id_sede', ['id_sede' => null]],
            'producto fuera de rango' => ['id_producto', ['id_producto' => '1000000000']],
            'cantidad 0' => ['cantidad', ['cantidad' => '0']],
            'cantidad 21' => ['cantidad', ['cantidad' => '21']],
            'cantidad decimal' => ['cantidad', ['cantidad' => '1.5']],
            'azúcar desconocida' => ['nivel_azucar', ['nivel_azucar' => 'mucha']],
            'leche desconocida' => ['tipo_leche', ['tipo_leche' => 'soya']],
            'más de 10 adiciones' => ['adiciones', ['adiciones' => range(1, 11)]],
            'adición repetida' => ['adiciones.0', ['adiciones' => ['1', '1']]],
            'adición no numérica' => ['adiciones.0', ['adiciones' => ['x']]],
            'observación larga' => ['observacion', ['observacion' => str_repeat('a', 151)]],
        ];
    }

    public function test_acepta_los_limites(): void
    {
        $datos = ['cantidad' => '20', 'adiciones' => range(1, 10), 'observacion' => str_repeat('ñ', 150)] + self::ITEM;

        $this->assertEquals($datos, $this->validar(AgregarAlCarritoRequest::class, $datos));
        $this->assertRechaza('cantidad', ActualizarCantidadRequest::class, ['cantidad' => '21']);
        $this->assertRechaza('id_sede', ElegirSedeRequest::class, ['id_sede' => 'abc']);
    }

    public function test_el_recojo_ignora_la_direccion(): void
    {
        $esperado = self::PEDIDO + ['tipo_entrega' => 'recojo', 'observaciones' => null];

        $this->assertEquals($esperado, $this->validar(ConfirmarPedidoRequest::class, $esperado + [
            'id_direccion' => '4', 'nueva_direccion' => ['direccion' => 'Calle 1'], 'costo_envio' => '0.00', 'total' => '0.01',
        ]));
    }

    public function test_domicilio_acepta_una_sola_direccion(): void
    {
        $base = self::PEDIDO + ['tipo_entrega' => 'domicilio'];
        $vacia = ['direccion' => null, 'distrito' => '', 'referencia' => null];
        $nueva = ['direccion' => 'Calle 1', 'distrito' => null, 'referencia' => 'Puerta azul'];

        // El formulario siempre envía los dos grupos de campos.
        $this->assertEquals(
            $base + ['id_direccion' => '4'],
            $this->validar(ConfirmarPedidoRequest::class, $base + ['id_direccion' => '4', 'nueva_direccion' => $vacia]),
        );
        $this->assertEquals(
            $base + ['nueva_direccion' => $nueva],
            $this->validar(ConfirmarPedidoRequest::class, $base + ['id_direccion' => '', 'nueva_direccion' => $nueva]),
        );

        $this->assertRechaza('id_direccion', ConfirmarPedidoRequest::class, $base);
        $this->assertRechaza('id_direccion', ConfirmarPedidoRequest::class, $base + ['nueva_direccion' => $vacia]);
        $this->assertRechaza('id_direccion', ConfirmarPedidoRequest::class, $base + ['id_direccion' => '4', 'nueva_direccion' => $nueva]);
    }

    /** @param array<string, mixed> $cambios */
    #[DataProvider('pedidosInvalidos')]
    public function test_confirmar_rechaza_datos_invalidos(string $campo, array $cambios): void
    {
        $this->assertRechaza($campo, ConfirmarPedidoRequest::class, $cambios + self::PEDIDO + ['tipo_entrega' => 'recojo']);
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function pedidosInvalidos(): array
    {
        $nueva = fn (array $datos) => ['tipo_entrega' => 'domicilio', 'nueva_direccion' => $datos];

        return [
            'sin carrito' => ['id_carrito', ['id_carrito' => null]],
            'sin sede' => ['id_sede', ['id_sede' => null]],
            'en el local' => ['tipo_entrega', ['tipo_entrega' => 'local']],
            'observaciones largas' => ['observaciones', ['observaciones' => str_repeat('a', 301)]],
            'solo distrito' => ['nueva_direccion.direccion', $nueva(['distrito' => 'Lima'])],
            'dirección larga' => ['nueva_direccion.direccion', $nueva(['direccion' => str_repeat('a', 151)])],
            'distrito largo' => ['nueva_direccion.distrito', $nueva(['direccion' => 'A', 'distrito' => str_repeat('a', 61)])],
            'campo desconocido' => ['nueva_direccion', $nueva(['direccion' => 'A', 'id_usuario' => '9'])],
            'dirección como texto' => ['nueva_direccion', ['tipo_entrega' => 'domicilio', 'nueva_direccion' => 'Calle 1']],
        ];
    }

    /**
     * @param  class-string<FormRequest>  $clase
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function validar(string $clase, array $datos): array
    {
        $solicitud = $clase::create('/prueba', 'POST', $datos);
        $solicitud->setContainer($this->app)->setRedirector($this->app['redirect']);
        $solicitud->validateResolved();

        return $solicitud->validated();
    }

    /**
     * @param  class-string<FormRequest>  $clase
     * @param  array<string, mixed>  $datos
     */
    private function assertRechaza(string $campo, string $clase, array $datos): void
    {
        try {
            $this->validar($clase, $datos);
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($campo, $error->errors());

            return;
        }

        $this->fail("Se debió rechazar {$campo}.");
    }
}
