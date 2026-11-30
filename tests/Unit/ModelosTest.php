<?php

namespace Tests\Unit;

use App\Enums\EstadoPedido;
use App\Enums\NivelAzucar;
use App\Enums\TipoEntrega;
use App\Enums\TipoLeche;
use App\Models\DetalleCarrito;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Support\EsquemaBase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/** Compara los modelos con los archivos SQL. No usa la base de datos. */
class ModelosTest extends TestCase
{
    /** @return array<string, array{class-string<Model>}> */
    public static function modelos(): array
    {
        $modelos = [];
        foreach (glob(__DIR__.'/../../app/Models/*.php') as $archivo) {
            $nombre = basename($archivo, '.php');
            $modelos[$nombre] = ['App\\Models\\'.$nombre];
        }

        return $modelos;
    }

    /** @param class-string<Model> $clase */
    #[DataProvider('modelos')]
    public function test_la_tabla_y_las_columnas_existen_en_el_sql(string $clase): void
    {
        $modelo = new $clase;
        $tablas = $this->tablasSql();

        $this->assertArrayHasKey($modelo->getTable(), $tablas);
        $this->assertFalse($modelo->usesTimestamps());

        $usadas = [$modelo->getKeyName(), ...$modelo->getFillable(), ...array_keys($modelo->getCasts())];
        $this->assertSame([], array_values(array_diff($usadas, $tablas[$modelo->getTable()])));
    }

    /** @param class-string<Model> $clase */
    #[DataProvider('modelos')]
    public function test_las_claves_de_las_relaciones_existen_en_el_sql(string $clase): void
    {
        $tablas = $this->tablasSql();
        $revisadas = 0;

        foreach ((new ReflectionClass($clase))->getMethods(ReflectionMethod::IS_PUBLIC) as $metodo) {
            $tipo = (string) $metodo->getReturnType();
            if ($metodo->class !== $clase || ! is_subclass_of($tipo, Relation::class)) {
                continue;
            }

            $relacion = (new $clase)->{$metodo->name}();
            $propia = $relacion->getParent()->getTable();
            $otra = $relacion->getRelated()->getTable();

            $columnas = match (true) {
                $relacion instanceof BelongsTo => [
                    [$propia, $relacion->getForeignKeyName()], [$otra, $relacion->getOwnerKeyName()],
                ],
                $relacion instanceof BelongsToMany => [
                    [$relacion->getTable(), $relacion->getForeignPivotKeyName()],
                    [$relacion->getTable(), $relacion->getRelatedPivotKeyName()],
                    ...array_map(fn ($columna) => [$relacion->getTable(), $columna], $relacion->getPivotColumns()),
                ],
                $relacion instanceof HasOneOrMany => [
                    [$otra, $relacion->getForeignKeyName()], [$propia, $relacion->getLocalKeyName()],
                ],
            };

            foreach ($columnas as [$tabla, $columna]) {
                $this->assertContains($columna, $tablas[$tabla], "{$clase}::{$metodo->name}() usa {$tabla}.{$columna}");
            }
            $revisadas++;
        }

        $this->assertGreaterThan(0, $revisadas);
    }

    public function test_cada_tabla_tiene_modelo_salvo_las_intermedias_y_la_de_imagenes(): void
    {
        $conModelo = array_map(fn (array $m) => (new $m[0])->getTable(), array_values(self::modelos()));

        $this->assertEqualsCanonicalizing(
            ['detalle_carrito_adicion', 'detalle_pedido_adicion', 'producto_imagen'],
            array_values(array_diff(array_keys($this->tablasSql()), $conModelo)),
        );
    }

    public function test_usuario_no_permite_asignar_rol_sede_ni_activo_desde_un_formulario(): void
    {
        $usuario = new Usuario;

        foreach (['rol', 'id_sede', 'activo'] as $campo) {
            $this->assertFalse($usuario->isFillable($campo));
        }
    }

    public function test_usuario_usa_password_hash_y_lo_oculta(): void
    {
        $usuario = new Usuario(['correo' => '  Ana@Correo.PE ', 'password_hash' => 'clave-de-prueba']);

        $this->assertSame('ana@correo.pe', $usuario->correo);
        $this->assertTrue(Hash::check('clave-de-prueba', $usuario->getAuthPassword()));
        $this->assertArrayNotHasKey('password_hash', $usuario->toArray());
        $this->assertNull($usuario->getRememberToken());
    }

    public function test_la_clave_de_personalizacion_junta_lineas_iguales_y_separa_las_distintas(): void
    {
        $clave = DetalleCarrito::clavePersonalizacion(NivelAzucar::Poca, TipoLeche::Entera, [3, 1], 'Sin hielo');

        $this->assertSame(64, strlen($clave));
        $this->assertSame($clave, DetalleCarrito::clavePersonalizacion(
            NivelAzucar::Poca, TipoLeche::Entera, ['1', '3', 3], '  sin   HIELO '));
        $this->assertNotSame($clave, DetalleCarrito::clavePersonalizacion(
            NivelAzucar::Extra, TipoLeche::Entera, [1, 3], 'Sin hielo'));
        $this->assertNotSame($clave, DetalleCarrito::clavePersonalizacion(
            NivelAzucar::Poca, TipoLeche::Entera, [1], 'Sin hielo'));
        $this->assertSame(
            DetalleCarrito::clavePersonalizacion(null, null),
            DetalleCarrito::clavePersonalizacion(null, null, [], '   '),
        );
    }

    public function test_un_pedido_a_domicilio_no_puede_saltarse_en_camino(): void
    {
        $pedido = new Pedido(['tipo_entrega' => TipoEntrega::Domicilio]);
        $pedido->estado = EstadoPedido::Listo;

        $this->assertTrue($pedido->puedePasarA(EstadoPedido::EnCamino));
        $this->assertFalse($pedido->puedePasarA(EstadoPedido::Entregado));
    }

    /** @return array<string, list<string>> Tablas y columnas después de todas las migraciones. */
    private function tablasSql(): array
    {
        $tablas = EsquemaBase::esperado()['tablas'];
        $sql = file_get_contents(database_path('sql/rf_tablas.sql'));

        preg_match_all('/^CREATE TABLE bananos\.(\w+) \((.*?)^\);/ms', $sql, $nuevas, PREG_SET_ORDER);
        foreach ($nuevas as [, $tabla, $cuerpo]) {
            preg_match_all('/^ {4}([a-z_]+)\s+[A-Za-z]/m', $cuerpo, $columnas);
            $tablas[$tabla] = $columnas[1];
        }

        preg_match_all('/^ALTER TABLE bananos\.(\w+)(.*?);$/ms', preg_replace('/--.*$/m', '', $sql), $cambios, PREG_SET_ORDER);
        foreach ($cambios as [, $tabla, $cuerpo]) {
            preg_match_all('/ADD COLUMN (\w+)/', $cuerpo, $columnas);
            array_push($tablas[$tabla], ...$columnas[1]);
        }

        return $tablas;
    }
}
