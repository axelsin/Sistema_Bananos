<?php

namespace Tests\Unit;

use App\Enums\Billetera;
use App\Enums\CanalNotificacion;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\NivelAzucar;
use App\Enums\RolUsuario;
use App\Enums\TipoComprobante;
use App\Enums\TipoEntrega;
use App\Enums\TipoLeche;
use App\Enums\TipoMovimientoInventario;
use App\Support\EsquemaBase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Compara los enums de PHP con los archivos SQL. No usa la base de datos. */
class EnumsTest extends TestCase
{
    /** @return array<string, array{class-string<\BackedEnum>, string}> */
    public static function enums(): array
    {
        return [
            'rol_usuario' => [RolUsuario::class, 'rol_usuario'],
            'estado_pedido' => [EstadoPedido::class, 'estado_pedido'],
            'tipo_entrega' => [TipoEntrega::class, 'tipo_entrega'],
            'metodo_pago' => [MetodoPago::class, 'metodo_pago'],
            'billetera' => [Billetera::class, 'billetera'],
            'estado_pago' => [EstadoPago::class, 'estado_pago'],
            'tipo_comprobante' => [TipoComprobante::class, 'tipo_comprobante'],
            'canal_notificacion' => [CanalNotificacion::class, 'canal_notificacion'],
            'nivel_azucar' => [NivelAzucar::class, 'nivel_azucar'],
            'tipo_leche' => [TipoLeche::class, 'tipo_leche'],
            'tipo_movimiento_inventario' => [TipoMovimientoInventario::class, 'tipo_movimiento_inventario'],
        ];
    }

    #[DataProvider('enums')]
    public function test_tiene_los_mismos_valores_y_orden_que_el_sql(string $enum, string $tipo): void
    {
        $this->assertSame($this->valoresSql()[$tipo], array_column($enum::cases(), 'value'));

        foreach ($enum::cases() as $caso) {
            $this->assertNotSame('', $caso->etiqueta());
        }
    }

    public function test_hay_un_enum_de_php_por_cada_tipo_del_sql(): void
    {
        $this->assertEqualsCanonicalizing(array_keys($this->valoresSql()), array_keys(self::enums()));
    }

    public function test_domicilio_pasa_por_en_camino_y_los_demas_no(): void
    {
        $listo = EstadoPedido::Listo;

        $this->assertSame([EstadoPedido::EnCamino], $listo->siguientes(TipoEntrega::Domicilio));
        $this->assertSame([EstadoPedido::Entregado], $listo->siguientes(TipoEntrega::Recojo));
        $this->assertSame([EstadoPedido::Entregado], $listo->siguientes(TipoEntrega::Local));
    }

    public function test_no_se_puede_cancelar_desde_que_empieza_la_preparacion(): void
    {
        $permitidos = array_filter(
            EstadoPedido::cases(),
            fn (EstadoPedido $estado) => $estado->puedePasarA(EstadoPedido::Cancelado, TipoEntrega::Recojo),
        );

        $this->assertSame([EstadoPedido::PendientePago, EstadoPedido::Recibido], array_values($permitidos));
    }

    public function test_los_estados_finales_no_tienen_siguientes(): void
    {
        foreach (EstadoPedido::cases() as $estado) {
            $this->assertSame($estado->esFinal(), $estado->siguientes(TipoEntrega::Domicilio) === []);
        }
    }

    public function test_un_pago_rechazado_solo_puede_corregirse(): void
    {
        $this->assertTrue(EstadoPago::Rechazado->puedePasarA(EstadoPago::Pendiente));
        $this->assertFalse(EstadoPago::Rechazado->puedePasarA(EstadoPago::Verificado));
        $this->assertFalse(EstadoPago::Reembolsado->puedePasarA(EstadoPago::Verificado));
    }

    /** @return array<string, list<string>> Valores después de todas las migraciones. */
    private function valoresSql(): array
    {
        $valores = EsquemaBase::esperado()['enums'];

        $sql = file_get_contents(database_path('sql/rf_tablas.sql'));
        preg_match_all('/CREATE TYPE bananos\.(\w+)\s+AS ENUM\s*\((.*?)\);/s', $sql, $tipos, PREG_SET_ORDER);
        foreach ($tipos as [, $tipo, $lista]) {
            preg_match_all("/'([^']+)'/", $lista, $coincidencias);
            $valores[$tipo] = $coincidencias[1];
        }

        $migracion = file_get_contents(database_path('migrations/2026_12_01_000200_add_enum_values.php'));
        preg_match_all("/ALTER TYPE bananos\.(\w+) ADD VALUE IF NOT EXISTS '(\w+)' (BEFORE|AFTER) '(\w+)'/", $migracion, $cambios, PREG_SET_ORDER);
        foreach ($cambios as [, $tipo, $nuevo, $lugar, $referencia]) {
            $posicion = array_search($referencia, $valores[$tipo], true) + ($lugar === 'AFTER' ? 1 : 0);
            array_splice($valores[$tipo], $posicion, 0, [$nuevo]);
        }

        return $valores;
    }
}
