<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\CategoriaDAO;
use App\DAO\Contracts\ProductoDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;

#[Group('postgres')]
class CatalogoTest extends DatabaseTestCase
{
    use CreaDatos;

    private ProductoDAO $productos;

    private int $idActor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->productos = $this->app->make(ProductoDAO::class);
        $this->idActor = $this->crearUsuario(RolUsuario::Administrador)->id_usuario;
    }

    public function test_crea_el_producto_con_su_imagen_y_stock_cero(): void
    {
        $this->crearSede();
        $this->crearSede(['activa' => false]);
        $contenido = "\x89PNG\x00\xff\\'\n".random_bytes(200);

        $producto = $this->productos->crear($this->datos('Jugo de piña'), $this->idActor, [
            'contenido' => $contenido, 'mime' => 'image/png',
        ]);
        $hash = hash('sha256', $contenido);

        $this->assertSame([0, 0], Inventario::where('id_producto', $producto->id_producto)->pluck('stock')->all());
        $this->assertSame("/productos/{$producto->id_producto}/imagen?v={$hash}", $producto->imagen_url);
        $this->assertSame(
            ['contenido' => $contenido, 'mime' => 'image/png', 'hash' => $hash],
            $this->productos->buscarImagen($producto->id_producto),
        );
    }

    public function test_reemplaza_y_quita_la_imagen(): void
    {
        $producto = $this->productos->crear($this->datos('Jugo'), $this->idActor, ['contenido' => 'a', 'mime' => 'image/png']);
        $id = $producto->id_producto;

        // Con una imagen nueva, se ignora $quitarImagen.
        $nuevo = $this->productos->actualizar($id, [], $this->idActor, ['contenido' => 'b', 'mime' => 'image/webp'], true);
        $this->assertNotSame($producto->imagen_url, $nuevo->imagen_url);
        $this->assertSame('b', $this->productos->buscarImagen($id)['contenido']);

        $this->assertNull($this->productos->actualizar($id, [], $this->idActor, null, true)->imagen_url);
        $this->assertNull($this->productos->buscarImagen($id));
    }

    public function test_un_nombre_repetido_no_deja_datos_a_medias(): void
    {
        $this->crearSede();
        $datos = $this->datos('Jugo');
        $this->productos->crear($datos, $this->idActor);

        try {
            $this->productos->crear(['nombre' => 'JUGO'] + $datos, $this->idActor, ['contenido' => 'a', 'mime' => 'image/png']);
            $this->fail('Debió rechazar el nombre.');
        } catch (NombreDuplicadoException) {
            $this->assertSame(1, Producto::count());
            $this->assertSame(1, Inventario::count());
            $this->assertSame(0, DB::table('producto_imagen')->count());
        }

        // En otra categoría sí se puede usar.
        $this->productos->crear($this->datos('Jugo'), $this->idActor);
        $this->assertSame(2, Producto::count());
    }

    public function test_los_filtros_se_combinan_y_buscan_los_comodines_como_texto(): void
    {
        $conSigno = $this->productos->crear($this->datos('Jugo 100% natural'), $this->idActor);
        $normal = $this->productos->crear($this->datos('Jugo de 100 frutas'), $this->idActor);
        $ids = fn (...$filtros) => $this->productos->paginar(...$filtros)->pluck('id_producto')->all();

        $this->assertSame([$conSigno->id_producto], $ids(buscar: '100%'));
        $this->assertCount(2, $ids(buscar: 'JUGO'));
        $this->assertSame([$normal->id_producto], $ids(idCategoria: $normal->id_categoria));
        $this->assertSame([], $ids(disponible: false));
        $this->assertSame([$normal->id_producto], $ids(buscar: 'jugo', ids: [$normal->id_producto]));
        $this->assertSame([], $ids(ids: []));
    }

    public function test_las_categorias_se_ordenan_y_no_repiten_el_nombre(): void
    {
        $categorias = $this->app->make(CategoriaDAO::class);
        $segunda = $categorias->crear(['nombre' => 'Jugos', 'orden' => 2], $this->idActor);
        $primera = $categorias->crear(['nombre' => 'Combos', 'orden' => 1], $this->idActor);
        $this->productos->crear(
            ['id_categoria' => $segunda->id_categoria, 'nombre' => 'Jugo', 'precio' => '8.00'],
            $this->idActor,
        );

        $this->assertSame(
            [$primera->id_categoria => 0, $segunda->id_categoria => 1],
            $categorias->listarConProductos()->pluck('productos_count', 'id_categoria')->all(),
        );

        // Desactivarla no cambia sus productos.
        $categorias->actualizar($segunda->id_categoria, ['activa' => false], $this->idActor);
        $this->assertTrue(Producto::firstOrFail()->disponible);
        $this->assertSame(['Jugos'], $categorias->listarConProductos('JUG', false)->pluck('nombre')->all());

        $this->expectException(NombreDuplicadoException::class);
        $categorias->actualizar($primera->id_categoria, ['nombre' => 'JUGOS'], $this->idActor);
    }

    /** @return array<string, mixed> datos de un producto en una categoría nueva */
    private function datos(string $nombre): array
    {
        $categoria = Categoria::create(['nombre' => 'Categoría '.(Categoria::count() + 1)]);

        return ['id_categoria' => $categoria->id_categoria, 'nombre' => $nombre, 'precio' => '8.00'];
    }
}
