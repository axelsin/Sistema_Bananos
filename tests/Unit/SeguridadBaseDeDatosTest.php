<?php

namespace Tests\Unit;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Models\Usuario;
use App\Support\BaseDePruebas;
use Database\Seeders\DemoSeeder;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Comprueba las protecciones sin conectarse a ninguna base de datos. */
class SeguridadBaseDeDatosTest extends TestCase
{
    public function test_phpunit_usa_la_base_local_de_pruebas_y_no_la_de_env(): void
    {
        $this->assertSame('127.0.0.1', config('database.connections.pgsql.host'));
        $this->assertSame('bananos_test', config('database.connections.pgsql.database'));
        $this->assertTrue(BaseDePruebas::esSegura());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function configuracionesInseguras(): array
    {
        return [
            'servidor remoto' => [['database.connections.pgsql.host' => 'db.example.com']],
            'DB_URL puede cambiar el servidor' => [['database.connections.pgsql.url' => 'postgresql://db.example.com/bananos_test']],
            'nombre sin _test' => [['database.connections.pgsql.database' => 'postgres']],
            'otro motor' => [['database.default' => 'sqlite']],
        ];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('configuracionesInseguras')]
    public function test_rechaza_una_base_que_no_es_de_pruebas(array $config): void
    {
        config($config);

        $this->assertFalse(BaseDePruebas::esSegura());
    }

    public function test_rechaza_la_base_de_pruebas_fuera_del_entorno_testing(): void
    {
        $this->app['env'] = 'local';

        $this->assertFalse(BaseDePruebas::esSegura());
    }

    public function test_los_usuarios_demo_exigen_base_local_y_una_contrasena(): void
    {
        DemoSeeder::comprobarEntorno('clave-de-prueba');

        $this->assertFallaDemo('clave-corta');
        $this->assertFallaDemo('');

        config(['database.connections.pgsql.host' => 'db.example.com']);
        $this->assertFallaDemo('clave-de-prueba');

        config(['database.connections.pgsql.host' => '127.0.0.1']);
        $this->app['env'] = 'production';
        $this->assertFallaDemo('clave-de-prueba');
    }

    public function test_el_comando_crea_un_administrador_sin_sede(): void
    {
        $this->mock(UsuarioDAO::class, function ($dao) {
            $dao->shouldReceive('buscarPorCorreo')->once()->andReturnNull();
            $dao->shouldReceive('crear')->once()
                ->with(Mockery::subset(['correo' => 'ana@bananos.pe', 'password_hash' => 'Clave12345']), RolUsuario::Administrador, null)
                ->andReturn(new Usuario);
        });

        $this->artisan('bananos:crear-administrador', ['correo' => 'ana@bananos.pe'])
            ->expectsQuestion('Nombre', 'Ana')
            ->expectsQuestion('Contraseña', 'Clave12345')
            ->expectsQuestion('Repite la contraseña', 'Clave12345')
            ->assertSuccessful();
    }

    public function test_el_comando_no_convierte_a_otro_usuario_en_administrador(): void
    {
        $cliente = new Usuario;
        $cliente->rol = RolUsuario::Cliente;

        $this->mock(UsuarioDAO::class, function ($dao) use ($cliente) {
            $dao->shouldReceive('buscarPorCorreo')->once()->andReturn($cliente);
            $dao->shouldNotReceive('crear');
            $dao->shouldNotReceive('actualizar');
        });

        $this->artisan('bananos:crear-administrador', ['correo' => 'cliente@correo.com'])->assertFailed();
    }

    public function test_el_comando_rechaza_contrasenas_debiles_o_distintas(): void
    {
        $this->mock(UsuarioDAO::class, function ($dao) {
            $dao->shouldReceive('buscarPorCorreo')->andReturnNull();
            $dao->shouldNotReceive('crear');
        });

        foreach ([['corta1', 'corta1'], ['Clave12345', 'Otra12345']] as [$clave, $repetida]) {
            $this->artisan('bananos:crear-administrador', ['correo' => 'ana@bananos.pe'])
                ->expectsQuestion('Nombre', 'Ana')
                ->expectsQuestion('Contraseña', $clave)
                ->expectsQuestion('Repite la contraseña', $repetida)
                ->assertFailed();
        }
    }

    private function assertFallaDemo(string $clave): void
    {
        try {
            DemoSeeder::comprobarEntorno($clave);
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('DemoSeeder debió detenerse.');
    }
}
