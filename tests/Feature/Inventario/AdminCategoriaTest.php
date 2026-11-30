<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\CategoriaDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use Illuminate\Database\Eloquent\Collection;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. El acceso por rol se prueba en AdminStockTest. */
class AdminCategoriaTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private const DATOS = ['nombre' => 'Jugos', 'descripcion' => 'De fruta', 'orden' => '2'];

    private MockInterface $categorias;

    protected function setUp(): void
    {
        parent::setUp();

        $this->categorias = $this->mock(CategoriaDAO::class);
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
    }

    public function test_muestra_las_categorias_con_los_filtros(): void
    {
        $this->categorias->expects('listarConProductos')->with('jug', false)
            ->andReturn(new Collection([$this->categoria()]));

        $this->get('/admin/categorias?buscar=jug&activa=0')
            ->assertOk()
            ->assertSee('&lt;b&gt;Jugos', false)
            ->assertSee('Inactiva')
            ->assertSee('name="activa" value="1"', false);

        $this->get('/admin/categorias?activa=quiza')
            ->assertRedirect(route('admin.categorias.index'))
            ->assertSessionHasErrors('activa');
    }

    public function test_crea_y_edita_sin_espacios_de_mas_ni_campos_extra(): void
    {
        $this->categorias->expects('crear')->with(self::DATOS, 1)->andReturn(new Categoria);
        $this->categorias->expects('actualizar')->with(2, self::DATOS, 1)->andReturn(new Categoria);
        $datos = ['nombre' => '  Jugos  ', 'activa' => '0', 'id_categoria' => '9'] + self::DATOS;

        $this->post('/admin/categorias', $datos)->assertRedirect(route('admin.categorias.index'));
        $this->put('/admin/categorias/2', $datos)->assertRedirect(route('admin.categorias.index'));
    }

    public function test_los_formularios_se_muestran_y_una_categoria_desconocida_responde_404(): void
    {
        $this->categorias->allows('buscar')->andReturnUsing(fn (int $id) => $id === 2 ? $this->categoria() : null);

        $this->get('/admin/categorias/crear')->assertOk()->assertSee('Crear categoría');
        $this->get('/admin/categorias/2/editar')->assertOk()->assertSee('name="orden"', false)->assertSee('value="4"', false);
        $this->get('/admin/categorias/3/editar')->assertNotFound();
    }

    public function test_un_nombre_repetido_es_un_error_del_campo(): void
    {
        $error = new NombreDuplicadoException('Ya existe una categoría con ese nombre.');
        $this->categorias->expects('crear')->andThrow($error);

        $this->from('/admin/categorias/crear')
            ->post('/admin/categorias', self::DATOS)
            ->assertRedirect('/admin/categorias/crear')
            ->assertSessionHasErrors(['nombre' => $error->getMessage()]);
    }

    public function test_cambia_solo_el_estado(): void
    {
        $this->categorias->expects('actualizar')->with(2, ['activa' => false], 1)->andReturn(new Categoria);

        $this->patch('/admin/categorias/2/estado', ['activa' => '0', 'nombre' => 'Otro'])->assertSessionHas('success');
        $this->patch('/admin/categorias/2/estado')->assertSessionHasErrors('activa');
    }

    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos(string $campo, mixed $valor): void
    {
        $this->categorias->shouldNotReceive('crear');

        $this->post('/admin/categorias', [$campo => $valor] + self::DATOS)->assertSessionHasErrors($campo);
    }

    /** @return array<string, array{string, mixed}> */
    public static function datosInvalidos(): array
    {
        return [
            'nombre vacío' => ['nombre', ' '],
            'nombre largo' => ['nombre', str_repeat('a', 61)],
            'descripción larga' => ['descripcion', str_repeat('a', 201)],
            'orden negativo' => ['orden', '-1'],
            'orden alto' => ['orden', '1000'],
            'orden decimal' => ['orden', '1.5'],
        ];
    }

    private function categoria(): Categoria
    {
        return (new Categoria)->forceFill([
            'id_categoria' => 2, 'nombre' => '<b>Jugos', 'descripcion' => null,
            'activa' => false, 'orden' => 4, 'productos_count' => 3,
        ]);
    }
}
