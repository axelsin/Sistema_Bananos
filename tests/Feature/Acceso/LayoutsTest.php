<?php

namespace Tests\Feature\Acceso;

use App\Enums\RolUsuario;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class LayoutsTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private function pagina(string $layout): string
    {
        return Blade::render(
            "@extends('layouts.{$layout}') @section('titulo', 'Título') @section('contenido')<h1>Contenido</h1>@endsection\n"
            ."@push('scripts')<script src=\"/extra.js\"></script>@endpush",
        );
    }

    private function agregarRuta(string $nombre): void
    {
        if (! Route::has($nombre)) {
            Route::get('/prueba/'.$nombre, fn () => '')->name($nombre);
            Route::getRoutes()->refreshNameLookups();
        }
    }

    public function test_cada_layout_muestra_el_contenido_y_los_scripts(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));

        foreach (['invitado', 'cliente', 'personal'] as $layout) {
            $html = $this->pagina($layout);

            $this->assertStringContainsString('<title>Título | ', $html);
            $this->assertStringContainsString('<h1>Contenido</h1>', $html);
            $this->assertStringContainsString('js/sondeo.js', $html);
            $this->assertStringContainsString('/extra.js', $html);
        }
    }

    public function test_el_menu_del_personal_depende_del_rol(): void
    {
        foreach (['caja.pagos.index', 'cocina.index', 'admin.reportes.index'] as $nombre) {
            $this->agregarRuta($nombre);
        }

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cocina));
        $cocina = $this->pagina('personal');
        $this->assertStringContainsString(route('cocina.index'), $cocina);
        $this->assertStringNotContainsString(route('caja.pagos.index'), $cocina);
        $this->assertStringNotContainsString(route('admin.reportes.index'), $cocina);

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
        $this->assertStringContainsString(route('admin.reportes.index'), $this->pagina('personal'));
    }

    public function test_salir_usa_post_y_el_cliente_consulta_sus_avisos(): void
    {
        foreach (['logout', 'cliente.notificaciones.index', 'cliente.notificaciones.nuevas'] as $nombre) {
            $this->agregarRuta($nombre);
        }

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente));
        $html = $this->pagina('cliente');

        $this->assertStringContainsString('<form method="POST" action="'.route('logout').'"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('data-url="'.route('cliente.notificaciones.nuevas').'"', $html);
        $this->assertStringContainsString('id="contador-notificaciones"', $html);
        $this->assertStringContainsString('js/avisos-cliente.js', $html);
        $this->assertStringNotContainsString('Perfil', $html);
    }

    public function test_los_avisos_se_muestran_sin_ejecutar_html(): void
    {
        session()->flash('error', '<script>alert(1)</script>');

        $html = $this->pagina('invitado');

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    public function test_la_paginacion_esta_en_espanol(): void
    {
        $html = (string) (new LengthAwarePaginator(['a'], 3, 1, 2))->links();

        $this->assertStringContainsString('Página 2 de 3', $html);
        $this->assertStringContainsString('Anterior', $html);
        $this->assertStringContainsString('Siguiente', $html);
    }
}
