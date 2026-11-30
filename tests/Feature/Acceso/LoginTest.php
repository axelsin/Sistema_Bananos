<?php

namespace Tests\Feature\Acceso;

use App\Enums\RolUsuario;
use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\Support\ProveedorEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class LoginTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private const CLAVE = 'clave-segura-1';

    private const ERROR = 'El correo o la contraseña no son correctos.';

    /** @param array<string, mixed> $datos */
    private function usarCuenta(array $datos = []): Usuario
    {
        $usuario = $this->usuarioEnMemoria(RolUsuario::Cliente, $datos + ['password_hash' => self::CLAVE]);

        Auth::provider('memoria', fn () => new ProveedorEnMemoria($usuario));
        config(['auth.providers.users.driver' => 'memoria']);

        return $usuario;
    }

    public function test_el_formulario_no_ofrece_recordar_ni_recuperar_la_clave(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('name="correo"', false)
            ->assertDontSee('remember')
            ->assertDontSee('Olvid');
    }

    public function test_entra_con_el_correo_normalizado_y_cambia_la_sesion(): void
    {
        $usuario = $this->usarCuenta();
        $this->get('/login');
        $anterior = session()->getId();

        $this->withSession(['url.intended' => url('/admin/usuarios')])
            ->post('/login', ['correo' => '  PRUEBA@Bananos.pe ', 'password' => self::CLAVE])
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($usuario);
        $this->assertNotSame($anterior, session()->getId());
    }

    public function test_muestra_el_mismo_error_en_todos_los_casos(): void
    {
        $this->usarCuenta();
        $this->post('/login', ['correo' => 'prueba@bananos.pe', 'password' => 'otra-clave-1'])
            ->assertSessionHasErrors(['correo' => self::ERROR]);
        $this->post('/login', ['correo' => 'nadie@bananos.pe', 'password' => self::CLAVE])
            ->assertSessionHasErrors(['correo' => self::ERROR]);
        $this->assertGuest();
    }

    public function test_una_cuenta_inactiva_no_entra(): void
    {
        $this->usarCuenta(['activo' => false]);

        $this->post('/login', ['correo' => 'prueba@bananos.pe', 'password' => self::CLAVE])
            ->assertSessionHasErrors(['correo' => self::ERROR]);
        $this->assertGuest();
    }

    public function test_limita_los_intentos_por_correo_aunque_cambien_las_mayusculas(): void
    {
        $this->usarCuenta();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['correo' => 'prueba@bananos.pe', 'password' => 'otra-clave-1']);
        }

        $respuesta = $this->post('/login', ['correo' => ' PRUEBA@bananos.pe', 'password' => self::CLAVE]);
        $respuesta->assertRedirect(route('login'))->assertSessionHasErrors('correo');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('correo'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertGuest();

        $this->postJson('/login', ['correo' => 'prueba@bananos.pe', 'password' => self::CLAVE])
            ->assertTooManyRequests();
    }

    public function test_limita_los_intentos_por_ip(): void
    {
        $this->usarCuenta();

        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['correo' => "nadie{$i}@bananos.pe", 'password' => 'otra-clave-1'])
                ->assertSessionHasErrors(['correo' => self::ERROR]);
        }

        $this->post('/login', ['correo' => 'prueba@bananos.pe', 'password' => self::CLAVE])
            ->assertSessionHasErrors('correo');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('correo'));
        $this->assertGuest();
    }

    public function test_una_lista_en_lugar_de_texto_no_rompe_el_formulario(): void
    {
        $this->from('/login')
            ->post('/login', ['correo' => ['x'], 'password' => ['y']])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['correo', 'password']);

        $this->from('/login')
            ->followingRedirects()
            ->post('/login', ['correo' => ['x'], 'password' => ['y']])
            ->assertOk()
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_salir_borra_la_sesion_y_solo_acepta_post(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente));
        $this->get('/logout')->assertMethodNotAllowed();

        $this->withSession(['dato' => 'anterior'])
            ->post('/logout')
            ->assertRedirect(route('login'))
            ->assertSessionMissing('dato');
        $this->assertGuest();
    }

    public function test_el_inicio_lleva_a_la_pantalla_de_cada_rol(): void
    {
        $rutas = [
            'cliente' => 'cliente.menu.index',
            'caja' => 'caja.pagos.index',
            'cocina' => 'cocina.index',
            'repartidor' => 'reparto.index',
            'administrador' => 'gestion.pedidos.index',
        ];

        foreach ($rutas as $ruta) {
            if (! Route::has($ruta)) {
                Route::get('/prueba/'.$ruta, fn () => '')->name($ruta);
                Route::getRoutes()->refreshNameLookups();
            }
        }

        foreach (RolUsuario::cases() as $rol) {
            $this->actingAs($this->usuarioEnMemoria($rol))
                ->withSession(['success' => 'Listo', '_flash' => ['old' => ['success'], 'new' => []]])
                ->get('/')
                ->assertRedirect(route($rutas[$rol->value]))
                ->assertSessionHas('success', 'Listo');

            $this->get('/login')->assertRedirect('/');
        }
    }

    public function test_el_inicio_sin_sesion_o_con_la_cuenta_inactiva_lleva_al_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cliente, ['activo' => false]))
            ->get('/')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_el_personal_sin_sede_ve_una_pagina_segura_con_salida(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Cocina, ['id_sede' => null]))
            ->get('/')
            ->assertOk()
            ->assertSee('no tiene una sede asignada')
            ->assertSee('action="'.route('logout').'"', false);
    }
}
