<?php

namespace Tests\Unit\Inventario;

use App\DAO\Contracts\InventarioDAO;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** No usa la base de datos. */
class InventarioDaoTest extends TestCase
{
    #[DataProvider('metodosInternos')]
    public function test_el_descuento_y_la_devolucion_exigen_una_transaccion(string $metodo): void
    {
        $this->expectException(LogicException::class);

        $this->app->make(InventarioDAO::class)->{$metodo}(1, null);
    }

    /** @return array<string, array{string}> */
    public static function metodosInternos(): array
    {
        return ['descontar' => ['descontarPorPedido'], 'devolver' => ['devolverPorPedido']];
    }

    /** @param array<int, int> $cantidades */
    #[DataProvider('cantidadesInvalidas')]
    public function test_consultar_sin_productos_o_sin_cantidad_es_un_error(array $cantidades): void
    {
        $this->expectException(OperacionInventarioInvalidaException::class);

        $this->app->make(InventarioDAO::class)->consultarFaltantes(1, $cantidades);
    }

    /** @return array<string, array{array<int, int>}> */
    public static function cantidadesInvalidas(): array
    {
        return [
            'sin productos' => [[]],
            'cero' => [[1 => 2, 2 => 0]],
            'negativa' => [[1 => -1]],
            'id inválido' => [[0 => 1]],
        ];
    }

    public function test_el_error_de_stock_incluye_todos_los_faltantes(): void
    {
        $faltantes = [
            ['id_producto' => 1, 'nombre' => 'Jugo', 'solicitado' => 3, 'disponible' => 1, 'motivo' => 'stock_insuficiente'],
            ['id_producto' => 2, 'nombre' => 'Batido', 'solicitado' => 1, 'disponible' => 0, 'motivo' => 'stock_insuficiente'],
        ];
        $error = new StockInsuficienteException($faltantes);

        $this->assertSame($faltantes, $error->faltantes);
        $this->assertStringContainsString('Jugo (se necesitan 3 y quedan 1)', $error->getMessage());
        $this->assertStringContainsString('Batido (se necesitan 1 y quedan 0)', $error->getMessage());
    }

    public function test_solo_convierte_las_restricciones_de_nombre(): void
    {
        $error = function (string $estado, string $mensaje): PDOException {
            $pdo = new PDOException('error');
            $pdo->errorInfo = [$estado, 7, $mensaje];

            return $pdo;
        };

        foreach (['categoria_nombre_key', 'ux_categoria_nombre_ci', 'producto_id_categoria_nombre_key', 'ux_producto_nombre_ci'] as $indice) {
            $this->assertNotNull(NombreDuplicadoException::desdeRestriccion(
                $error('23505', "ERROR:  duplicate key value violates unique constraint \"{$indice}\"\nDETAIL:  Key exists."),
            ));
        }

        // El nombre de la restricción puede aparecer en los datos, pero eso no cuenta.
        $this->assertNull(NombreDuplicadoException::desdeRestriccion(
            $error('23505', "ERROR:  unique constraint \"otra_key\"\nDETAIL:  Key (nombre)=(categoria_nombre_key) exists."),
        ));
        $this->assertNull(NombreDuplicadoException::desdeRestriccion($error('23514', 'ux_producto_nombre_ci')));
    }
}
