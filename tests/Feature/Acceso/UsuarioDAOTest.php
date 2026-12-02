<?php

namespace Tests\Feature\Acceso;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Exceptions\Acceso\SedeNoDisponibleException;
use App\Exceptions\ReglaNegocioException;
use App\Models\Direccion;
use App\Models\Usuario;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Group;
use Tests\DatabaseTestCase;
use Tests\Support\CreaDatos;
use Throwable;

#[Group('postgres')]
class UsuarioDAOTest extends DatabaseTestCase
{
    use CreaDatos;

    private function dao(): UsuarioDAO
    {
        return $this->app->make(UsuarioDAO::class);
    }

    /** @return array<string, string> */
    private function datos(string $correo): array
    {
        return ['nombre' => 'Luis Prueba', 'correo' => $correo, 'password_hash' => 'clave-segura-1'];
    }

    /** @param class-string<Throwable> $clase */
    private function assertLanza(string $clase, Closure $operacion): void
    {
        try {
            $operacion();
        } catch (Throwable $error) {
            $this->assertInstanceOf($clase, $error);

            return;
        }

        $this->fail("Se esperaba {$clase}.");
    }

    public function test_el_registro_crea_un_cliente_activo_con_su_direccion_principal(): void
    {
        $cliente = $this->dao()->registrarCliente(
            $this->datos(' ANA@Prueba.pe '),
            ['direccion' => 'Calle de prueba 123', 'distrito' => 'Lince', 'referencia' => null],
        );

        $this->assertSame('ana@prueba.pe', $cliente->correo);
        $this->assertSame(RolUsuario::Cliente, $cliente->rol);
        $this->assertNull($cliente->id_sede);
        $this->assertTrue($cliente->activo);
        $this->assertTrue(Hash::check('clave-segura-1', $cliente->password_hash));

        $direccion = Direccion::where('id_usuario', $cliente->id_usuario)->sole();
        $this->assertTrue($direccion->principal);
        $this->assertSame('Lince', $direccion->distrito);
    }

    public function test_el_registro_se_deshace_si_falla_la_direccion_o_se_repite_el_correo(): void
    {
        $this->assertLanza(QueryException::class, fn () => $this->dao()->registrarCliente(
            $this->datos('ana@prueba.pe'),
            ['direccion' => str_repeat('a', 151)],
        ));
        $this->assertFalse(Usuario::where('correo', 'ana@prueba.pe')->exists());

        $this->dao()->registrarCliente($this->datos('ana@prueba.pe'), ['direccion' => 'Calle 1']);
        $this->assertLanza(CorreoEnUsoException::class, fn () => $this->dao()->registrarCliente(
            $this->datos('ANA@prueba.pe'),
            ['direccion' => 'Calle 2'],
        ));
        $this->assertSame(1, Usuario::where('correo', 'ana@prueba.pe')->count());
        $this->assertFalse(Direccion::where('direccion', 'Calle 2')->exists());
    }

    public function test_un_administrador_no_puede_desactivarse_ni_cambiar_su_rol(): void
    {
        $administrador = $this->crearUsuario(RolUsuario::Administrador);
        $this->crearUsuario(RolUsuario::Administrador);
        $sede = $this->crearSede();
        $id = $administrador->id_usuario;

        $this->assertLanza(ReglaNegocioException::class, fn () => $this->dao()->cambiarActivo($id, $id, false));
        $this->assertLanza(ReglaNegocioException::class, fn () => $this->dao()->actualizarPersonal(
            $id, $id, ['nombre' => 'Otro'], RolUsuario::Caja, $sede->id_sede,
        ));

        $administrador->refresh();
        $this->assertTrue($administrador->activo);
        $this->assertSame(RolUsuario::Administrador, $administrador->rol);

        $editado = $this->dao()->actualizarPersonal($id, $id, ['nombre' => 'Otro'], RolUsuario::Administrador, null);
        $this->assertSame('Otro', $editado->nombre);
    }

    public function test_siempre_queda_un_administrador_activo(): void
    {
        $primero = $this->crearUsuario(RolUsuario::Administrador);
        $segundo = $this->crearUsuario(RolUsuario::Administrador);

        $this->dao()->cambiarActivo($primero->id_usuario, $segundo->id_usuario, false);

        // El segundo ya había abierto la pantalla, pero el DAO vuelve a comprobar su cuenta.
        $this->assertLanza(AuthorizationException::class, fn () => $this->dao()
            ->cambiarActivo($segundo->id_usuario, $primero->id_usuario, false));
        $this->assertLanza(AuthorizationException::class, fn () => $this->dao()
            ->actualizarPersonal($segundo->id_usuario, $primero->id_usuario, [], RolUsuario::Caja, $this->crearSede()->id_sede));
        $this->assertLanza(AuthorizationException::class, fn () => $this->dao()
            ->crearPersonal($segundo->id_usuario, $this->datos('luis@prueba.pe'), RolUsuario::Administrador, null));

        $primero->refresh();
        $this->assertTrue($primero->activo);
        $this->assertSame(RolUsuario::Administrador, $primero->rol);
        $this->assertFalse(Usuario::where('correo', 'luis@prueba.pe')->exists());
    }

    public function test_bloquea_a_los_administradores_en_orden_y_despues_la_cuenta(): void
    {
        $administrador = $this->crearUsuario(RolUsuario::Administrador);
        $caja = $this->crearUsuario(RolUsuario::Caja, $this->crearSede());

        DB::enableQueryLog();
        $this->dao()->cambiarActivo($administrador->id_usuario, $caja->id_usuario, false);
        $bloqueos = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            fn (string $sql) => str_contains($sql, 'for update'),
        ));
        DB::disableQueryLog();

        $this->assertCount(2, $bloqueos);
        $this->assertStringContainsString('order by "id_usuario" asc for update', $bloqueos[0]);
        $this->assertStringContainsString('"activo" =', $bloqueos[0]);
    }

    public function test_nunca_muestra_ni_cambia_clientes(): void
    {
        $id = $this->crearUsuario(RolUsuario::Administrador)->id_usuario;
        $cliente = $this->crearUsuario();
        $sede = $this->crearSede();

        $this->assertNull($this->dao()->buscarPersonal($cliente->id_usuario));
        $this->assertFalse($this->dao()->listarPersonal([], 100)->contains('id_usuario', $cliente->id_usuario));
        $this->assertLanza(ModelNotFoundException::class, fn () => $this->dao()->cambiarActivo($id, $cliente->id_usuario, false));
        $this->assertLanza(ModelNotFoundException::class, fn () => $this->dao()
            ->actualizarPersonal($id, $cliente->id_usuario, [], RolUsuario::Caja, $sede->id_sede));
        $this->assertLanza(ReglaNegocioException::class, fn () => $this->dao()
            ->crearPersonal($id, $this->datos('luis@prueba.pe'), RolUsuario::Cliente, null));

        $this->assertSame(RolUsuario::Cliente, $cliente->refresh()->rol);
        $this->assertTrue($cliente->activo);
    }

    public function test_una_sede_inactiva_solo_se_conserva_si_ya_estaba_asignada(): void
    {
        $id = $this->crearUsuario(RolUsuario::Administrador)->id_usuario;
        $sede = $this->crearSede();
        $inactiva = $this->crearSede(['activa' => false]);

        foreach ([null, $inactiva->id_sede, 999999999] as $idSede) {
            $this->assertLanza(SedeNoDisponibleException::class, fn () => $this->dao()
                ->crearPersonal($id, $this->datos('luis@prueba.pe'), RolUsuario::Cocina, $idSede));
        }

        $cocina = $this->dao()->crearPersonal($id, $this->datos('luis@prueba.pe'), RolUsuario::Cocina, $sede->id_sede);
        $sede->update(['activa' => false]);

        $editado = $this->dao()->actualizarPersonal($id, $cocina->id_usuario, [], RolUsuario::Caja, $sede->id_sede);
        $this->assertSame($sede->id_sede, $editado->id_sede);
        $this->assertLanza(SedeNoDisponibleException::class, fn () => $this->dao()
            ->actualizarPersonal($id, $cocina->id_usuario, [], RolUsuario::Caja, $inactiva->id_sede));

        // Un administrador nunca tiene sede, aunque se envíe una.
        $ascendido = $this->dao()->actualizarPersonal($id, $cocina->id_usuario, [], RolUsuario::Administrador, $sede->id_sede);
        $this->assertNull($ascendido->id_sede);
    }

    public function test_desactivar_se_puede_repetir_y_el_correo_no_se_repite(): void
    {
        $id = $this->crearUsuario(RolUsuario::Administrador)->id_usuario;
        $caja = $this->crearUsuario(RolUsuario::Caja, $this->crearSede());

        $this->assertFalse($this->dao()->cambiarActivo($id, $caja->id_usuario, false)->activo);
        $this->assertFalse($this->dao()->cambiarActivo($id, $caja->id_usuario, false)->activo);
        $this->assertTrue($this->dao()->cambiarActivo($id, $caja->id_usuario, true)->activo);

        $this->assertLanza(CorreoEnUsoException::class, fn () => $this->dao()
            ->crearPersonal($id, $this->datos($caja->correo), RolUsuario::Administrador, null));
    }

    public function test_los_filtros_buscan_texto_rol_y_sede(): void
    {
        $sede = $this->crearSede();
        $caja = $this->crearUsuario(RolUsuario::Caja, $sede);
        $caja->update(['nombre' => 'Luis 100%']);
        $this->crearUsuario(RolUsuario::Cocina, $sede);

        foreach ([['texto' => 'LUIS 100%'], ['texto' => $caja->correo], ['rol' => 'caja', 'id_sede' => $sede->id_sede]] as $filtros) {
            $lista = $this->dao()->listarPersonal($filtros);
            $this->assertSame([$caja->id_usuario], collect($lista->items())->pluck('id_usuario')->all());
            $this->assertTrue($lista->items()[0]->relationLoaded('sede'));
        }

        $this->assertCount(0, $this->dao()->listarPersonal(['texto' => 'Luis_100'])->items());
    }
}
