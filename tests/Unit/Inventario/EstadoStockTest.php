<?php

namespace Tests\Unit\Inventario;

use App\DAO\Contracts\InventarioDAO;
use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Support\EstadoStock;
use Database\Seeders\InventarioSeeder;
use InvalidArgumentException;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** No usa la base de datos. */
class EstadoStockTest extends TestCase
{
    #[DataProvider('niveles')]
    public function test_el_nivel_depende_del_stock_y_del_minimo(int $stock, int $minimo, EstadoStock $esperado): void
    {
        $this->assertSame($esperado, EstadoStock::desde($stock, $minimo));
    }

    /** @return array<string, array{int, int, EstadoStock}> */
    public static function niveles(): array
    {
        return [
            'sin stock' => [0, 5, EstadoStock::Agotado],
            'sin stock ni mínimo' => [0, 0, EstadoStock::Agotado],
            'última unidad' => [1, 5, EstadoStock::Bajo],
            'igual al mínimo' => [5, 5, EstadoStock::Bajo],
            'sobre el mínimo' => [6, 5, EstadoStock::Normal],
            'mínimo en cero' => [1, 0, EstadoStock::Normal],
        ];
    }

    public function test_el_minimo_por_defecto_es_el_mismo_que_en_la_tabla(): void
    {
        $this->assertMatchesRegularExpression(
            '/stock_minimo\s+INT NOT NULL DEFAULT '.InventarioDAO::MINIMO_POR_DEFECTO.'\b/',
            file_get_contents(database_path('sql/rf_tablas.sql')),
        );
    }

    public function test_una_venta_no_se_registra_a_mano(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->registrar(TipoMovimientoInventario::Venta, 1);
    }

    public function test_la_cantidad_de_un_movimiento_debe_ser_positiva(): void
    {
        $this->expectException(OperacionInventarioInvalidaException::class);

        $this->registrar(TipoMovimientoInventario::Merma, -1);
    }

    public function test_el_stock_de_ejemplo_no_se_carga_en_produccion(): void
    {
        $this->app['env'] = 'production';
        $dao = $this->mock(InventarioDAO::class, fn (MockInterface $dao) => $dao->shouldNotReceive('registrarInicial'));

        $this->expectException(RuntimeException::class);
        (new InventarioSeeder)->run($dao);
    }

    private function registrar(TipoMovimientoInventario $tipo, int $unidades): void
    {
        $this->app->make(InventarioDAO::class)
            ->registrarMovimiento(1, 1, $tipo, $unidades, 'Motivo de prueba', '11111111-1111-4111-8111-111111111111', 1);
    }
}
