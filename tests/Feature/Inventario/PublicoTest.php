<?php

namespace Tests\Feature\Inventario;

use App\DAO\Contracts\ProductoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;
use Tests\TestCase;

/** No usa la base de datos. */
class PublicoTest extends TestCase
{
    public function test_muestra_la_disponibilidad_sin_sesion_ni_stock_exacto(): void
    {
        $this->simularSede(true);
        $this->mock(ProductoDAO::class, fn (MockInterface $dao) => $dao
            ->expects('menuPorSede')->with(3)->andReturn($this->menu()));

        $respuesta = $this->get('/sedes/3/disponibilidad')->assertOk()->assertExactJson([
            'sede_activa' => true,
            'productos' => [
                ['id_producto' => 1, 'disponible' => true],
                ['id_producto' => 2, 'disponible' => false],
            ],
        ]);

        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        $this->assertSame([], $respuesta->headers->getCookies());
    }

    public function test_una_sede_inactiva_o_desconocida_responde_409(): void
    {
        foreach ([false, null] as $activa) {
            $this->simularSede($activa);
            $this->mock(ProductoDAO::class, fn (MockInterface $dao) => $dao->shouldNotReceive('menuPorSede'));

            $respuesta = $this->get('/sedes/3/disponibilidad')
                ->assertConflict()
                ->assertExactJson(['sede_activa' => false, 'productos' => []]);

            $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        }
    }

    public function test_las_rutas_publicas_no_usan_el_grupo_web_y_tienen_limites_separados(): void
    {
        $limites = [];
        foreach (['sedes.disponibilidad', 'productos.imagen'] as $nombre) {
            $middleware = Route::getRoutes()->getByName($nombre)->gatherMiddleware();
            $this->assertCount(1, $middleware);
            $limites[] = $middleware[0];
        }

        $this->assertSame(['throttle:disponibilidad', 'throttle:imagenes'], $limites);
        $this->get('/sedes/9999999999/disponibilidad')->assertNotFound();
    }

    public function test_la_imagen_se_entrega_con_cabeceras_seguras_y_etag(): void
    {
        $hash = hash('sha256', 'contenido');
        $this->simularImagen(['contenido' => 'contenido', 'mime' => 'image/png', 'hash' => $hash]);

        $respuesta = $this->get("/productos/5/imagen?v={$hash}")
            ->assertOk()
            ->assertContent('contenido')
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('ETag', "\"{$hash}\"");
        $this->assertStringContainsString('immutable', $respuesta->headers->get('Cache-Control'));
        $this->assertSame([], $respuesta->headers->getCookies());

        $sinVersion = $this->get('/productos/5/imagen?v=otra')->assertOk();
        $this->assertStringContainsString('no-cache', $sinVersion->headers->get('Cache-Control'));

        $this->get('/productos/5/imagen', ['If-None-Match' => "\"{$hash}\""])
            ->assertStatus(304)
            ->assertContent('');
    }

    public function test_no_entrega_una_imagen_que_falta_o_de_otro_tipo(): void
    {
        $this->simularImagen(null);
        $this->get('/productos/5/imagen')->assertNotFound();

        $this->simularImagen(['contenido' => '<svg/>', 'mime' => 'image/svg+xml', 'hash' => 'x']);
        $this->get('/productos/5/imagen')->assertNotFound();
    }

    public function test_la_tarjeta_distingue_un_producto_agotado(): void
    {
        if (! Route::has('cliente.menu.show')) {
            Route::get('/prueba-menu/{idProducto}', fn () => '')->name('cliente.menu.show');
            Route::getRoutes()->refreshNameLookups();
        }

        $tarjeta = fn (Producto $producto) => (string) $this->view('cliente.menu._producto', ['producto' => $producto]);
        $url = route('cliente.menu.show', [1]);

        $disponible = $tarjeta($this->producto(1, true, '<b>Jugo</b>'));
        $this->assertStringContainsString('data-producto-id="1"', $disponible);
        $this->assertStringContainsString(' href="'.$url.'"', $disponible);
        $this->assertStringContainsString('data-agotado  hidden', $disponible);
        $this->assertStringContainsString('&lt;b&gt;Jugo&lt;/b&gt;', $disponible);
        $this->assertStringContainsString('img/producto-sin-imagen.svg', $disponible);
        $this->assertFileExists(public_path('img/producto-sin-imagen.svg'));

        $agotado = $tarjeta($this->producto(1, false));
        $this->assertStringNotContainsString(' href="', $agotado);
        $this->assertStringContainsString('aria-disabled="true"', $agotado);
        $this->assertStringNotContainsString('hidden>', $agotado);
    }

    private function simularSede(?bool $activa): void
    {
        $sede = $activa === null ? null : new Sede(['nombre' => 'Sede', 'activa' => $activa]);

        $this->mock(SedeDAO::class, fn (MockInterface $dao) => $dao->allows('buscar')->with(3)->andReturn($sede));
    }

    /** @param array{contenido:string,mime:string,hash:string}|null $imagen */
    private function simularImagen(?array $imagen): void
    {
        $this->mock(ProductoDAO::class, fn (MockInterface $dao) => $dao
            ->allows('buscarImagen')->with(5)->andReturn($imagen));
    }

    /** @return Collection<int, Categoria> */
    private function menu(): Collection
    {
        $categorias = [];
        foreach ([1 => true, 2 => false] as $id => $disponible) {
            $categorias[] = (new Categoria(['nombre' => "Categoría {$id}"]))
                ->setRelation('productos', new Collection([$this->producto($id, $disponible)]));
        }

        return new Collection($categorias);
    }

    private function producto(int $id, bool $disponible, string $nombre = 'Jugo'): Producto
    {
        return (new Producto)->forceFill([
            'id_producto' => $id,
            'nombre' => $nombre,
            'descripcion' => null,
            'precio' => '8.00',
            'imagen_url' => null,
            'disponible_en_sede' => $disponible,
        ]);
    }
}
