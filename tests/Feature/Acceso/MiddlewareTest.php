<?php

namespace Tests\Feature\Acceso;

use App\Enums\RolUsuario;
use Illuminate\Support\Facades\Route;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class MiddlewareTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('login')) {
            Route::middleware('web')->get('/login', fn () => 'login')->name('login');
            Route::getRoutes()->refreshNameLookups();
        }

        Route::middleware(['web', 'auth', 'activa', 'rol:caja,administrador'])
            ->get('/prueba-acceso', fn () => 'permitido');
    }

    public function test_sin_sesion_no_se_puede_entrar(): void
    {
        $this->get('/prueba-acceso')->assertRedirect(route('login'));
        $this->getJson('/prueba-acceso')->assertUnauthorized();
    }

    public function test_solo_entran_los_roles_indicados(): void
    {
        foreach (RolUsuario::cases() as $rol) {
            $permitido = in_array($rol, [RolUsuario::Caja, RolUsuario::Administrador], true);

            $this->actingAs($this->usuarioEnMemoria($rol))
                ->get('/prueba-acceso')
                ->assertStatus($permitido ? 200 : 403);
        }
    }

    public function test_el_personal_sin_sede_no_entra(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Caja, ['id_sede' => null]))
            ->get('/prueba-acceso')
            ->assertForbidden();
    }

    public function test_una_cuenta_desactivada_pierde_la_sesion(): void
    {
        $inactivo = $this->usuarioEnMemoria(RolUsuario::Administrador, ['activo' => false]);

        $this->actingAs($inactivo)
            ->withSession(['dato' => 'anterior'])
            ->get('/prueba-acceso')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error')
            ->assertSessionMissing('dato');
        $this->assertGuest();

        $this->actingAs($inactivo)->getJson('/prueba-acceso')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->assertGuest();
    }
}
