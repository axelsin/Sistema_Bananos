<?php

namespace Tests\Feature\Acceso;

use App\DAO\Contracts\SedeDAO;
use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Exceptions\Acceso\SedeNoDisponibleException;
use App\Exceptions\ReglaNegocioException;
use App\Models\Sede;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;

/** No usa la base de datos: los DAO son simulados. */
class PersonalTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    private MockInterface $usuarios;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuarios = $this->mock(UsuarioDAO::class);
        $this->mock(SedeDAO::class)->allows('listar')->andReturn(new Collection([
            $this->sede(3, 'Sede Norte', true),
            $this->sede(4, 'Sede Sur', false),
            $this->sede(5, 'Sede Este', false),
        ]));
    }

    private function sede(int $id, string $nombre, bool $activa): Sede
    {
        $sede = (new Sede)->forceFill(['id_sede' => $id, 'nombre' => $nombre, 'activa' => $activa]);
        $sede->exists = true;

        return $sede;
    }

    private function entrarComoAdministrador(): void
    {
        $this->actingAs($this->usuarioEnMemoria(RolUsuario::Administrador));
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function formulario(array $cambios = []): array
    {
        return $cambios + [
            'nombre' => 'Luis Prueba',
            'correo' => ' LUIS@Bananos.pe ',
            'celular' => '',
            'rol' => 'caja',
            'id_sede' => '3',
            'password' => 'clave-segura-1',
            'password_confirmation' => 'clave-segura-1',
        ];
    }

    public function test_solo_entra_el_administrador(): void
    {
        $rutas = [
            ['GET', '/admin/usuarios'],
            ['GET', '/admin/usuarios/crear'],
            ['POST', '/admin/usuarios'],
            ['GET', '/admin/usuarios/7/editar'],
            ['PUT', '/admin/usuarios/7'],
            ['PATCH', '/admin/usuarios/7/activo'],
        ];

        foreach ($rutas as [$metodo, $url]) {
            $this->call($metodo, $url)->assertRedirect(route('login'));
        }

        foreach (RolUsuario::cases() as $rol) {
            if ($rol === RolUsuario::Administrador) {
                continue;
            }

            $this->actingAs($this->usuarioEnMemoria($rol));
            foreach ($rutas as [$metodo, $url]) {
                $this->call($metodo, $url)->assertForbidden();
            }
        }
    }

    public function test_no_hay_ruta_para_borrar_cuentas(): void
    {
        $this->entrarComoAdministrador();

        $this->delete('/admin/usuarios/7')->assertMethodNotAllowed();
        $this->get('/admin/usuarios/1234567890/editar')->assertNotFound();
    }

    public function test_lista_al_personal_con_filtros_y_permisos(): void
    {
        $propia = $this->usuarioEnMemoria(RolUsuario::Administrador)->setRelation('sede', null);
        $caja = $this->usuarioEnMemoria(RolUsuario::Caja, ['id_usuario' => 7, 'nombre' => '<b>Luis</b>'])
            ->setRelation('sede', $this->sede(3, 'Sede Norte', true));
        $filtros = ['texto' => 'luis', 'rol' => 'caja', 'id_sede' => '3'];

        $this->usuarios->shouldReceive('listarPersonal')->once()->with($filtros)
            ->andReturn(new LengthAwarePaginator([$propia, $caja], 40, 20, 1, ['path' => '/admin/usuarios']));

        $this->entrarComoAdministrador();
        $this->get('/admin/usuarios?'.http_build_query($filtros + ['activo' => '1']))
            ->assertOk()
            ->assertSee('&lt;b&gt;Luis&lt;/b&gt;', false)
            ->assertDontSee('<b>Luis</b>', false)
            ->assertSee('Tu cuenta')
            ->assertSee(route('admin.usuarios.activo', ['idUsuario' => 7]), false)
            ->assertDontSee(route('admin.usuarios.activo', ['idUsuario' => 1]), false)
            ->assertSee('Permisos de cada rol')
            ->assertSee('Solo ve su sede.')
            ->assertSee('texto=luis&amp;rol=caja&amp;id_sede=3&amp;page=2', false);
    }

    public function test_un_filtro_no_valido_vuelve_a_la_lista_sin_filtros(): void
    {
        $this->usuarios->shouldNotReceive('listarPersonal');
        $this->entrarComoAdministrador();

        foreach (['rol=cliente', 'rol[]=caja', 'id_sede=abc', 'id_sede=9999999999', 'texto[]=x'] as $filtro) {
            $this->get('/admin/usuarios?'.$filtro)->assertRedirect(route('admin.usuarios.index'));
        }
    }

    public function test_crea_una_cuenta_con_datos_normalizados(): void
    {
        $this->usuarios->shouldReceive('crearPersonal')->once()->with(
            1,
            [
                'nombre' => 'Luis Prueba',
                'correo' => 'luis@bananos.pe',
                'telefono' => null,
                'password_hash' => 'clave-segura-1',
            ],
            RolUsuario::Caja,
            3,
        )->andReturn(new Usuario);

        $this->entrarComoAdministrador();
        $this->post('/admin/usuarios', $this->formulario(['activo' => '0', 'id_usuario' => '99']))
            ->assertRedirect(route('admin.usuarios.index'))
            ->assertSessionHas('success');
    }

    public function test_el_administrador_se_guarda_sin_sede(): void
    {
        $this->usuarios->shouldReceive('crearPersonal')->once()
            ->withArgs(fn ($actor, $datos, $rol, $idSede) => $rol === RolUsuario::Administrador && $idSede === null)
            ->andReturn(new Usuario);

        $this->entrarComoAdministrador();
        $this->post('/admin/usuarios', $this->formulario(['rol' => 'administrador']))->assertSessionHasNoErrors();
    }

    /** @return array<string, array{string, mixed}> */
    public static function datosNoValidos(): array
    {
        return [
            'rol cliente' => ['rol', 'cliente'],
            'rol que no existe' => ['rol', 'gerente'],
            'rol en una lista' => ['rol', ['caja']],
            'sin sede' => ['id_sede', ''],
            'sede en una lista' => ['id_sede', ['3']],
            'sede fuera de rango' => ['id_sede', '2147483648'],
            'celular no válido' => ['celular', '12345'],
            'correo no válido' => ['correo', 'luis@bananos'],
            'sin clave' => ['password', ''],
            'clave débil' => ['password', 'abcdefgh'],
        ];
    }

    #[DataProvider('datosNoValidos')]
    public function test_rechaza_datos_no_validos_y_vuelve_a_mostrar_el_formulario(string $campo, mixed $valor): void
    {
        $this->usuarios->shouldNotReceive('crearPersonal');
        $this->entrarComoAdministrador();

        $datos = $this->formulario([$campo => $valor]);
        $this->post('/admin/usuarios', $datos)->assertSessionHasErrors($campo);

        $this->from('/admin/usuarios/crear')
            ->followingRedirects()
            ->post('/admin/usuarios', $datos)
            ->assertOk()
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_al_editar_la_clave_es_opcional(): void
    {
        $this->usuarios->shouldReceive('actualizarPersonal')->once()
            ->withArgs(fn ($actor, $id, $datos, $rol, $idSede) => $actor === 1 && $id === 7
                && ! array_key_exists('password_hash', $datos) && $rol === RolUsuario::Caja && $idSede === 3)
            ->andReturn(new Usuario);

        $this->entrarComoAdministrador();
        $this->put('/admin/usuarios/7', $this->formulario(['password' => '', 'password_confirmation' => '']))
            ->assertRedirect(route('admin.usuarios.index'));

        // Si solo se llenó la confirmación, se avisa en lugar de ignorarla.
        $this->put('/admin/usuarios/7', $this->formulario(['password' => '']))
            ->assertSessionHasErrors('password');
    }

    public function test_al_editar_solo_se_ofrece_una_sede_inactiva_si_ya_estaba_asignada(): void
    {
        $this->usuarios->shouldReceive('buscarPersonal')->with(7)
            ->andReturn($this->usuarioEnMemoria(RolUsuario::Caja, ['id_usuario' => 7, 'id_sede' => 4]));
        $this->entrarComoAdministrador();

        $this->get('/admin/usuarios/7/editar')
            ->assertOk()
            ->assertSee('Sede Norte')
            ->assertSee('Sede Sur (inactiva)')
            ->assertDontSee('Sede Este');
        $this->get('/admin/usuarios/crear')->assertOk()->assertDontSee('Sede Sur');
    }

    public function test_al_editar_su_cuenta_no_puede_elegir_otro_rol(): void
    {
        $this->usuarios->shouldReceive('buscarPersonal')->with(1)
            ->andReturn($this->usuarioEnMemoria(RolUsuario::Administrador));
        $this->entrarComoAdministrador();

        $this->get('/admin/usuarios/1/editar')
            ->assertOk()
            ->assertSee('No puedes cambiar tu propio rol.')
            ->assertDontSee('<select id="rol"', false);
    }

    public function test_un_cliente_o_una_cuenta_inexistente_da_404(): void
    {
        $this->usuarios->shouldReceive('buscarPersonal')->andReturnNull();
        $this->usuarios->shouldReceive('actualizarPersonal')->andThrow(new ModelNotFoundException);
        $this->usuarios->shouldReceive('cambiarActivo')->andThrow(new ModelNotFoundException);
        $this->entrarComoAdministrador();

        $this->get('/admin/usuarios/7/editar')->assertNotFound();
        $this->put('/admin/usuarios/7', $this->formulario())->assertNotFound();
        $this->patch('/admin/usuarios/7/activo', ['activo' => '0'])->assertNotFound();
    }

    public function test_el_correo_repetido_y_la_sede_no_disponible_son_errores_del_formulario(): void
    {
        $this->usuarios->shouldReceive('crearPersonal')->once()->andThrow(new CorreoEnUsoException);
        $this->usuarios->shouldReceive('actualizarPersonal')->once()->andThrow(new SedeNoDisponibleException);
        $this->entrarComoAdministrador();

        $this->post('/admin/usuarios', $this->formulario())->assertSessionHasErrors('correo');
        $this->assertNull(session()->getOldInput('password'));
        $this->put('/admin/usuarios/7', $this->formulario())->assertSessionHasErrors('id_sede');
    }

    public function test_activar_recibe_el_valor_final_y_no_alterna(): void
    {
        $this->usuarios->shouldReceive('cambiarActivo')->twice()->with(1, 7, false)
            ->andReturn($this->usuarioEnMemoria(RolUsuario::Caja, ['activo' => false]));
        $this->usuarios->shouldReceive('cambiarActivo')->once()->with(1, 7, true)
            ->andReturn($this->usuarioEnMemoria(RolUsuario::Caja));
        $this->entrarComoAdministrador();

        foreach (['0', '0', '1'] as $activo) {
            $this->patch('/admin/usuarios/7/activo', ['activo' => $activo])->assertSessionHas('success');
        }

        $this->patch('/admin/usuarios/7/activo')->assertSessionHasErrors('activo');
        $this->patch('/admin/usuarios/7/activo', ['activo' => 'quizás'])->assertSessionHasErrors('activo');
    }

    public function test_muestra_las_reglas_del_dao_y_da_403_si_ya_no_es_administrador(): void
    {
        $this->usuarios->shouldReceive('cambiarActivo')->with(1, 1, false)
            ->andThrow(new ReglaNegocioException('No puedes desactivar tu propia cuenta.'));
        $this->usuarios->shouldReceive('cambiarActivo')->with(1, 7, false)
            ->andThrow(new AuthorizationException('Tu cuenta ya no es de un administrador activo.'));
        $this->entrarComoAdministrador();

        $this->patch('/admin/usuarios/1/activo', ['activo' => '0'])
            ->assertSessionHas('error', 'No puedes desactivar tu propia cuenta.');
        $this->patch('/admin/usuarios/7/activo', ['activo' => '0'])->assertForbidden();
    }
}
