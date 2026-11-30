<?php

namespace Tests\Feature\Reportes;

use App\DAO\Contracts\ReporteDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\RolUsuario;
use App\Models\Sede;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Unit\Reportes\FilasDeEjemplo;

/** Estas pruebas usan DAO simulados: no necesitan una base de datos. */
class PantallaReporteTest extends TestCase
{
    use FilasDeEjemplo;

    private ReporteDAO&MockInterface $reportes;

    protected function setUp(): void
    {
        parent::setUp();

        // En Lima todavía es 11 de noviembre; en UTC ya es 12.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 20:30', 'America/Lima'));

        $sede = new Sede(['nombre' => 'Centro', 'activa' => true]);
        $sede->id_sede = 1;
        $this->mock(SedeDAO::class, function (MockInterface $sedes) use ($sede): void {
            $sedes->allows('listar')->andReturn(new Collection([$sede]));
            $sedes->allows('buscar')->andReturnUsing(fn (int $idSede) => $idSede === 1 ? $sede : null);
        });
        $this->reportes = $this->mock(ReporteDAO::class);
    }

    #[DataProvider('rolesSinAcceso')]
    public function test_solo_el_administrador_puede_verlo(RolUsuario $rol): void
    {
        $this->reportes->expects('recaudacion')->never();
        $this->actingAs($this->usuario($rol));

        foreach (['index', 'excel', 'pdf'] as $ruta) {
            $this->get(route("admin.reportes.{$ruta}"))->assertForbidden();
        }
    }

    /** @return array<string, array{RolUsuario}> */
    public static function rolesSinAcceso(): array
    {
        $roles = [];
        foreach (RolUsuario::cases() as $rol) {
            if ($rol !== RolUsuario::Administrador) {
                $roles[$rol->value] = [$rol];
            }
        }

        return $roles;
    }

    public function test_sin_sesion_no_se_puede_entrar(): void
    {
        $this->reportes->expects('recaudacion')->never();

        $this->getJson(route('admin.reportes.excel'))->assertUnauthorized();
    }

    public function test_sin_filtros_muestra_el_dia_de_hoy_en_lima(): void
    {
        $this->esperarConsulta('2026-11-11', '2026-11-11', null);

        $this->comoAdministrador()->get(route('admin.reportes.index'))
            ->assertOk()
            ->assertSeeInOrder(['Días', 'Sedes', 'Sin sede', 'Productos', 'Envío', 'Métodos', 'Subtotal Yape/Plin (ya incluido)'])
            ->assertSee('-21.50')
            ->assertSee('Descargar Excel');
    }

    public function test_acepta_31_dias_y_una_sede(): void
    {
        $this->esperarConsulta('2026-10-12', '2026-11-11', 1);

        $this->comoAdministrador()
            ->get(route('admin.reportes.index', ['desde' => '2026-10-12', 'hasta' => '2026-11-11', 'id_sede' => '1']))
            ->assertOk();
    }

    /** @param array<string, mixed> $filtros */
    #[DataProvider('filtrosInvalidos')]
    public function test_un_filtro_invalido_no_consulta_ni_redirige_sin_fin(array $filtros, string $campo): void
    {
        $this->reportes->expects('recaudacion')->never();
        $this->comoAdministrador();

        foreach (['excel', 'pdf', 'index'] as $ruta) {
            $url = route("admin.reportes.{$ruta}", $filtros);
            $this->from($url)->get($url)
                ->assertRedirect(route('admin.reportes.index'))
                ->assertSessionHasErrors($campo);
        }

        // La redirección muestra el formulario y tampoco hace la consulta.
        $this->get(route('admin.reportes.index'))->assertOk()->assertDontSee('Descargar Excel');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function filtrosInvalidos(): array
    {
        return [
            'formato' => [['desde' => '10/11/2026', 'hasta' => '2026-11-11'], 'desde'],
            'fecha inexistente' => [['desde' => '2026-11-01', 'hasta' => '2026-11-31'], 'hasta'],
            'año cero' => [['desde' => '0000-01-01', 'hasta' => '0000-01-01'], 'desde'],
            'falta una fecha' => [['desde' => '2026-11-10'], 'hasta'],
            'fecha como lista' => [['desde' => ['2026-11-10'], 'hasta' => '2026-11-11'], 'desde'],
            'orden' => [['desde' => '2026-11-11', 'hasta' => '2026-11-10'], 'hasta'],
            'fecha futura' => [['desde' => '2026-11-11', 'hasta' => '2026-11-12'], 'hasta'],
            '32 días' => [['desde' => '2026-10-11', 'hasta' => '2026-11-11'], 'hasta'],
            'sede que no es un número' => [['id_sede' => 'x'], 'id_sede'],
            'sede inexistente' => [['id_sede' => '99'], 'id_sede'],
        ];
    }

    public function test_si_los_totales_no_coinciden_avisa_y_bloquea_las_descargas(): void
    {
        Log::spy();
        $this->reportes->allows('recaudacion')->andReturn($this->reporte($this->filas('51.61')));
        $this->comoAdministrador();
        $filtros = ['desde' => '2026-11-09', 'hasta' => '2026-11-11'];

        $this->get(route('admin.reportes.index', $filtros))
            ->assertOk()
            ->assertSee('los totales no coinciden')
            ->assertDontSee('Descargar Excel')
            ->assertDontSee('Descargar PDF');

        foreach (['excel', 'pdf'] as $ruta) {
            // Aunque la página anterior sea la descarga, vuelve al reporte.
            $url = route("admin.reportes.{$ruta}", $filtros);
            $this->from($url)->get($url)
                ->assertRedirect(route('admin.reportes.index', $filtros))
                ->assertSessionHas('error');
        }

        Log::shouldHaveReceived('error')->times(3)->with(Mockery::type('string'), [
            'desde' => '2026-11-09',
            'hasta' => '2026-11-11',
            'id_sede' => null,
            'desgloses' => ['día', 'sede', 'producto', 'método de pago'],
        ]);
    }

    #[DataProvider('descargas')]
    public function test_descarga_el_reporte_sin_guardarlo_en_cache(string $ruta, string $inicio, string $extension): void
    {
        $this->esperarConsulta('2026-11-09', '2026-11-11', null);

        $respuesta = $this->comoAdministrador()
            ->get(route("admin.reportes.{$ruta}", ['desde' => '2026-11-09', 'hasta' => '2026-11-11']))
            ->assertOk()
            ->assertDownload("recaudacion-2026-11-09-a-2026-11-11.{$extension}");

        $this->assertStringStartsWith($inicio, $respuesta->getContent());
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('private'));
        $this->assertTrue($respuesta->headers->hasCacheControlDirective('no-store'));
    }

    /** @return array<string, array{string, string, string}> */
    public static function descargas(): array
    {
        return ['Excel' => ['excel', 'PK', 'xlsx'], 'PDF' => ['pdf', '%PDF-', 'pdf']];
    }

    public function test_el_pdf_muestra_los_filtros_y_protege_el_texto(): void
    {
        $this->view('admin.reportes.pdf', [
            'reporte' => $this->reporte($this->filas(nombreCombo: '<b>Combo</b>')),
            'encabezado' => ['Sede' => 'Todas las sedes', 'Generado (hora de Lima)' => '11/11/2026 20:30:00'],
        ])
            ->assertSee('Todas las sedes')
            ->assertSee('11/11/2026 20:30:00')
            ->assertSee('<b>Combo</b>')
            ->assertDontSee('<b>Combo</b>', false);
    }

    private function esperarConsulta(string $desde, string $hasta, ?int $idSede): void
    {
        $this->reportes->expects('recaudacion')
            ->withArgs(fn (CarbonImmutable $d, CarbonImmutable $h, ?int $sede) => $sede === $idSede
                && $d->format('Y-m-d H:i:sP') === "{$desde} 00:00:00-05:00"
                && $h->format('Y-m-d H:i:sP') === "{$hasta} 00:00:00-05:00")
            ->andReturn($this->reporte());
    }

    private function comoAdministrador(): static
    {
        return $this->actingAs($this->usuario(RolUsuario::Administrador));
    }

    private function usuario(RolUsuario $rol): Usuario
    {
        return (new Usuario)->forceFill([
            'id_usuario' => 1,
            'id_sede' => $rol->requiereSede() ? 1 : null,
            'nombre' => 'Usuario de prueba',
            'correo' => 'usuario@prueba.pe',
            'rol' => $rol,
            'activo' => true,
        ]);
    }
}
