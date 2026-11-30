<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\CategoriaDAO;
use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\PresenceVerifierInterface;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class AdminProductoTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private const DATOS = [
        'id_categoria' => '2', 'nombre' => 'Jugo de piña', 'descripcion' => 'Natural', 'precio' => '8.50',
        'disponible' => '1', 'permite_azucar' => '1', 'permite_leche' => '0', 'permite_adiciones' => '1',
    ];

    private MockInterface $productos;

    /** @var list<string> */
    private array $archivos = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Reemplaza la consulta de la regla "exists": solo existe la categoría 2.
        $verificador = Mockery::mock(PresenceVerifierInterface::class);
        $verificador->allows('getCount')->andReturnUsing(
            fn (string $tabla, string $columna, mixed $valor) => (int) ($tabla === 'categoria' && (int) $valor === 2),
        );
        $this->app['validator']->setPresenceVerifier($verificador);

        $this->productos = $this->mock(ProductoDAO::class);
        $this->mock(CategoriaDAO::class)->allows('listar')->andReturn(new Collection([
            (new Categoria)->forceFill(['id_categoria' => 2, 'nombre' => 'Jugos', 'activa' => false]),
        ]));
        $this->mock(InventarioDAO::class);
        $this->mock(SedeDAO::class);

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->archivos, 'is_file'));

        parent::tearDown();
    }

    public function test_el_formulario_no_tiene_stock_ni_imagen_url(): void
    {
        $this->get('/admin/productos/crear')
            ->assertOk()
            ->assertSee('Jugos (inactiva: no aparece en la carta)')
            ->assertSee('name="permite_leche"', false)
            ->assertDontSee('name="stock', false)
            ->assertDontSee('name="imagen_url"', false);
    }

    public function test_crea_el_producto_solo_con_los_datos_permitidos(): void
    {
        $this->productos->expects('crear')
            ->with(self::DATOS, 1, null)
            ->andReturn((new Producto)->forceFill(['id_producto' => 5]));

        $this->post('/admin/productos', [
            'nombre' => "  Jugo   de\tpiña ", 'stock' => '50', 'imagen_url' => 'https://ejemplo.pe/x.png', 'formulario' => 'producto',
        ] + self::DATOS)
            ->assertRedirect(route('admin.productos.edit', ['idProducto' => 5]).'#stock')
            ->assertSessionHas('success');
    }

    public function test_un_nombre_repetido_es_un_error_del_campo(): void
    {
        $error = new NombreDuplicadoException('Ya existe un producto con ese nombre en la categoría.');
        $this->productos->expects('crear')->andThrow($error);
        $this->productos->expects('actualizar')->andThrow($error);

        foreach (['post' => '/admin/productos', 'put' => '/admin/productos/5'] as $metodo => $url) {
            $this->from('/admin/productos/crear')
                ->{$metodo}($url, self::DATOS)
                ->assertRedirect('/admin/productos/crear')
                ->assertSessionHasErrors(['nombre' => $error->getMessage()])
                ->assertSessionHasInput('precio', '8.50');
        }
    }

    public function test_actualiza_la_imagen_o_la_quita(): void
    {
        $contenido = $this->png();
        $this->productos->expects('actualizar')
            ->with(5, self::DATOS, 1, ['contenido' => $contenido, 'mime' => 'image/png'], false)
            ->andReturn(new Producto);
        $this->productos->expects('actualizar')
            ->with(5, self::DATOS, 1, null, true)
            ->andReturn(new Producto);

        // El nombre y el tipo que envía el navegador no importan.
        $this->put('/admin/productos/5', self::DATOS + ['imagen' => $this->archivo($contenido, 'foto.txt', 'text/plain')])
            ->assertSessionHasNoErrors();
        $this->put('/admin/productos/5', self::DATOS + ['quitar_imagen' => '1'])->assertSessionHasNoErrors();
    }

    public function test_acepta_jpg_y_webp(): void
    {
        $this->productos->expects('crear')->twice()
            ->withArgs(fn (array $datos, int $idActor, ?array $imagen) => in_array($imagen['mime'], ['image/jpeg', 'image/webp'], true))
            ->andReturn((new Producto)->forceFill(['id_producto' => 5]));

        foreach (['imagejpeg', 'imagewebp'] as $guardar) {
            $this->post('/admin/productos', self::DATOS + ['imagen' => $this->archivo($this->imagen($guardar), 'foto', '')])
                ->assertSessionHasNoErrors();
        }
    }

    public function test_rechaza_imagenes_que_no_cumplen_por_su_contenido(): void
    {
        $this->productos->shouldNotReceive('crear');

        $casos = [
            'SVG con nombre de PNG' => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'HTML con nombre de PNG' => '<!DOCTYPE html><html><body>hola</body></html>',
            'GIF con nombre de PNG' => $this->imagen('imagegif'),
            'PNG sin datos' => "\x89PNG\r\n\x1a\n",
            'más de 3000 píxeles' => $this->png(3001, 1),
            'más de 1 MB' => $this->png().str_repeat('x', 1024 * 1024),
        ];

        foreach ($casos as $contenido) {
            $this->post('/admin/productos', self::DATOS + ['imagen' => $this->archivo($contenido, 'foto.png', 'image/png')])
                ->assertSessionHasErrors('imagen');
        }
    }

    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos(string $campo, mixed $valor): void
    {
        $this->productos->shouldNotReceive('crear');

        $this->post('/admin/productos', [$campo => $valor] + self::DATOS)->assertSessionHasErrors($campo);
    }

    /** @return array<string, array{string, mixed}> */
    public static function datosInvalidos(): array
    {
        return [
            'precio cero' => ['precio', '0'],
            'precio alto' => ['precio', '10000'],
            'tres decimales' => ['precio', '8.505'],
            'notación científica' => ['precio', '1e2'],
            'precio negativo' => ['precio', '-1'],
            'precio con signo' => ['precio', '+5.00'],
            'nombre vacío' => ['nombre', '   '],
            'nombre largo' => ['nombre', str_repeat('a', 81)],
            'nombre como lista' => ['nombre', ['a']],
            'categoría desconocida' => ['id_categoria', '9'],
            'categoría fuera de rango' => ['id_categoria', '99999999999'],
            'opción inválida' => ['permite_leche', 'quizá'],
            'imagen como texto' => ['imagen', 'foto.png'],
        ];
    }

    public function test_acepta_los_precios_limite(): void
    {
        $this->productos->expects('crear')->twice()->andReturn((new Producto)->forceFill(['id_producto' => 5]));

        foreach (['0.01', '9999.99'] as $precio) {
            $this->post('/admin/productos', ['precio' => $precio] + self::DATOS)->assertSessionHasNoErrors();
        }
    }

    public function test_cambia_la_disponibilidad_sin_tocar_otros_datos(): void
    {
        $this->productos->expects('actualizar')->with(5, ['disponible' => false], 1)->andReturn(new Producto);

        $this->from('/admin/productos?sede=3')
            ->patch('/admin/productos/5/disponibilidad', ['disponible' => '0', 'precio' => '1.00'])
            ->assertRedirect('/admin/productos?sede=3')
            ->assertSessionHas('success');
        $this->patch('/admin/productos/5/disponibilidad')->assertSessionHasErrors('disponible');
    }

    private function archivo(string $contenido, string $nombre, string $tipo): UploadedFile
    {
        // UploadedFile::fake() no sirve aquí: toma el tipo del nombre y no del contenido.
        $ruta = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($ruta, $contenido);
        $this->archivos[] = $ruta;

        return new UploadedFile($ruta, $nombre, $tipo, null, true);
    }

    private function png(int $ancho = 2, int $alto = 2): string
    {
        return $this->imagen('imagepng', $ancho, $alto);
    }

    private function imagen(string $guardar, int $ancho = 2, int $alto = 2): string
    {
        if (! function_exists($guardar)) {
            $this->markTestSkipped("Falta {$guardar} en la extensión GD.");
        }

        ob_start();
        $guardar(imagecreatetruecolor($ancho, $alto));

        return (string) ob_get_clean();
    }
}
