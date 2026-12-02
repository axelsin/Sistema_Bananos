<?php

namespace Tests\Feature\Acceso;

use App\DAO\Contracts\UsuarioDAO;
use App\DAO\Eloquent\EloquentUsuarioDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreaUsuariosEnMemoria;
use Tests\TestCase;
use Throwable;

/** No usa la base de datos. */
class RegistroTest extends TestCase
{
    use CreaUsuariosEnMemoria;

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function formulario(array $cambios = []): array
    {
        $datos = $cambios + [
            'nombre' => 'Ana Prueba',
            'correo' => ' ANA@Bananos.pe ',
            'celular' => '987654321',
            'direccion' => 'Calle de prueba 123',
            'distrito' => 'Lince',
            'referencia' => 'Frente al parque',
            'password' => 'clave-segura-1',
        ];

        return $datos + ['password_confirmation' => $datos['password']];
    }

    public function test_crea_un_cliente_e_ignora_los_campos_agregados(): void
    {
        $cliente = $this->usuarioEnMemoria(RolUsuario::Cliente);

        $this->mock(UsuarioDAO::class, function (MockInterface $dao) use ($cliente): void {
            $dao->shouldReceive('registrarCliente')->once()->with(
                [
                    'nombre' => 'Ana Prueba',
                    'correo' => 'ana@bananos.pe',
                    'telefono' => '987654321',
                    'password_hash' => 'clave-segura-1',
                ],
                ['direccion' => 'Calle de prueba 123', 'distrito' => 'Lince', 'referencia' => 'Frente al parque'],
            )->andReturn($cliente);
        });

        $this->post('/registro', $this->formulario([
            'celular' => '+51 987654321',
            'rol' => 'administrador', 'activo' => '0', 'id_sede' => '1', 'id_usuario' => '9', 'principal' => '0',
        ]))->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($cliente);
    }

    /** @return array<string, array{string, mixed}> */
    public static function datosNoValidos(): array
    {
        return [
            'nombre vacío' => ['nombre', ''],
            'nombre en una lista' => ['nombre', ['x']],
            'correo sin dominio completo' => ['correo', 'ana@bananos'],
            'correo con espacios' => ['correo', '"ana b"@bananos.pe'],
            'correo en una lista' => ['correo', ['ana@bananos.pe']],
            'celular que no empieza con 9' => ['celular', '187654321'],
            'celular corto' => ['celular', '98765432'],
            'celular con letras' => ['celular', '98765432a'],
            'sin dirección' => ['direccion', ''],
            'sin distrito' => ['distrito', ''],
            'sin referencia' => ['referencia', ''],
            'referencia larga' => ['referencia', str_repeat('a', 151)],
            'clave corta' => ['password', 'abc1234'],
            'clave sin números' => ['password', 'solamenteletras'],
            'clave sin letras' => ['password', '1234567890'],
            'clave de 73 bytes' => ['password', str_repeat('a', 72).'1'],
            'clave de 38 caracteres y 75 bytes' => ['password', str_repeat('ñ', 37).'1'],
            'clave con byte nulo' => ['password', "clave-segura\0001"],
            'clave en una lista' => ['password', ['clave-segura-1']],
        ];
    }

    #[DataProvider('datosNoValidos')]
    public function test_rechaza_datos_no_validos(string $campo, mixed $valor): void
    {
        $this->mock(UsuarioDAO::class)->shouldNotReceive('registrarCliente');

        $this->from('/registro')
            ->post('/registro', $this->formulario([$campo => $valor]))
            ->assertRedirect('/registro')
            ->assertSessionHasErrors($campo);

        $this->assertNull(session()->getOldInput('password'));
        $this->assertGuest();

        $this->from('/registro')
            ->followingRedirects()
            ->post('/registro', $this->formulario([$campo => $valor]))
            ->assertOk()
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_la_clave_debe_coincidir_y_puede_tener_72_bytes(): void
    {
        $dao = $this->mock(UsuarioDAO::class);
        $dao->shouldReceive('registrarCliente')->once()->andReturn($this->usuarioEnMemoria(RolUsuario::Cliente));

        $this->post('/registro', $this->formulario(['password_confirmation' => 'otra-clave-1']))
            ->assertSessionHasErrors('password');
        $this->post('/registro', $this->formulario(['password' => str_repeat('a', 71).'1']))
            ->assertSessionHasNoErrors();
    }

    public function test_un_correo_repetido_es_un_error_del_formulario(): void
    {
        $this->mock(UsuarioDAO::class)
            ->shouldReceive('registrarCliente')->once()->andThrow(new CorreoEnUsoException);

        $this->from('/registro')
            ->post('/registro', $this->formulario())
            ->assertRedirect('/registro')
            ->assertSessionHasErrors(['correo' => 'Ese correo ya está registrado.']);

        $this->assertSame('Ana Prueba', session()->getOldInput('nombre'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertGuest();
    }

    public function test_el_dao_solo_traduce_el_indice_del_correo(): void
    {
        $this->assertInstanceOf(CorreoEnUsoException::class, $this->errorDelDao('ux_usuario_correo_ci'));
        $this->assertInstanceOf(CorreoEnUsoException::class, $this->errorDelDao('usuario_correo_key'));
        $this->assertInstanceOf(
            UniqueConstraintViolationException::class,
            $this->errorDelDao('ux_direccion_principal'),
        );
    }

    private function errorDelDao(string $indice): ?Throwable
    {
        $pdo = new PDOException('duplicado');
        $pdo->errorInfo = ['23505', 7, "ERROR:  duplicate key value violates unique constraint \"{$indice}\""];

        DB::shouldReceive('transaction')->once()->andThrow(
            new UniqueConstraintViolationException('pgsql', 'insert into usuario (correo) values (?)', ['x'], $pdo),
        );

        try {
            (new EloquentUsuarioDAO)->registrarCliente([], []);
        } catch (Throwable $error) {
            return $error;
        }

        return null;
    }

    public function test_limita_los_registros_por_ip(): void
    {
        $this->mock(UsuarioDAO::class)->shouldNotReceive('registrarCliente');

        for ($i = 0; $i < 10; $i++) {
            $this->post('/registro', ['correo' => "ana{$i}@bananos.pe"]);
        }

        $this->post('/registro', $this->formulario())
            ->assertRedirect(route('registro'))
            ->assertSessionHasErrors('correo');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('correo'));
        $this->assertNull(session()->getOldInput('password'));
    }
}
