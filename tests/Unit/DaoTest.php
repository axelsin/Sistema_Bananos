<?php

namespace Tests\Unit;

use App\DAO\Eloquent\EloquentDAO;
use App\Exceptions\ReglaNegocioException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use LogicException;
use PDOException;
use Tests\TestCase;

/** No usa la base de datos. */
class DaoTest extends TestCase
{
    public function test_cada_interfaz_tiene_su_implementacion_en_el_contenedor(): void
    {
        $archivos = glob(app_path('DAO/Contracts/*.php'));
        $this->assertNotEmpty($archivos);

        foreach ($archivos as $archivo) {
            $nombre = basename($archivo, '.php');
            $dao = $this->app->make("App\\DAO\\Contracts\\{$nombre}");

            $this->assertInstanceOf("App\\DAO\\Eloquent\\Eloquent{$nombre}", $dao);
            $this->assertInstanceOf(EloquentDAO::class, $dao);
        }
    }

    public function test_muestra_solo_el_mensaje_de_la_regla_y_no_el_sql(): void
    {
        $pdo = new PDOException('SQLSTATE[P0001]: Raise exception');
        $pdo->errorInfo = ['P0001', 7, "ERROR:  El pago del pedido 5 aún no está verificado\nCONTEXT:  PL/pgSQL function fn_x() line 20"];

        foreach ([$pdo, new QueryException('pgsql', 'update pedido set estado = ?', ['recibido'], $pdo)] as $error) {
            $regla = ReglaNegocioException::desdeBaseDeDatos($error);

            $this->assertSame('El pago del pedido 5 aún no está verificado', $regla->getMessage());
            $this->assertSame($error, $regla->getPrevious());
        }
    }

    public function test_no_convierte_otros_errores_de_la_base(): void
    {
        $duplicado = new PDOException('duplicado');
        $duplicado->errorInfo = ['23505', 7, 'ERROR:  duplicate key value'];

        $this->assertNull(ReglaNegocioException::desdeBaseDeDatos($duplicado));
        $this->assertNull(ReglaNegocioException::desdeBaseDeDatos(new PDOException('sin conexión')));
    }

    public function test_avisa_si_un_metodo_interno_se_llama_sin_transaccion(): void
    {
        $dao = new class extends EloquentDAO
        {
            public function interno(): void
            {
                $this->exigirTransaccion();
            }
        };

        $this->expectException(LogicException::class);
        $dao->interno();
    }

    public function test_una_regla_incumplida_se_muestra_como_aviso_o_json(): void
    {
        Route::middleware('web')->get('/prueba-regla', fn () => throw new ReglaNegocioException('Sin stock'));

        $this->getJson('/prueba-regla')->assertConflict()->assertExactJson(['message' => 'Sin stock']);
        $this->from('/')->get('/prueba-regla')->assertRedirect('/')->assertSessionHas('error', 'Sin stock');
    }
}
