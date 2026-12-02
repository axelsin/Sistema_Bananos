<?php

namespace Tests\Unit;

use App\Support\EsquemaBase;
use Tests\TestCase;

/** No usa la base de datos: lee el script y compara listas. */
class EsquemaBaseTest extends TestCase
{
    public function test_el_script_tiene_todos_los_objetos_y_nada_destructivo(): void
    {
        $esperado = EsquemaBase::esperado();

        $this->assertCount(13, $esperado['tablas']);
        $this->assertCount(7, $esperado['enums']);
        $this->assertCount(5, $esperado['vistas']);
        $this->assertCount(8, $esperado['funciones']);
        $this->assertCount(11, $esperado['triggers']);
        $this->assertDoesNotMatchRegularExpression('/^\s*(DROP|TRUNCATE|DELETE|CREATE SCHEMA)\b/mi', EsquemaBase::sql());
    }

    public function test_lee_las_columnas_sin_confundirlas_con_restricciones(): void
    {
        $tablas = EsquemaBase::esperado()['tablas'];

        $this->assertSame(
            ['id_pago', 'id_pedido', 'metodo', 'monto', 'estado', 'referencia', 'comprobante_url',
                'fecha_pago', 'fecha_verificacion', 'id_verificador'],
            $tablas['pago'],
        );
        $this->assertSame(
            ['id_detalle_carrito', 'id_carrito', 'id_producto', 'cantidad', 'observacion'],
            $tablas['detalle_carrito'],
        );
        $this->assertCount(16, $tablas['pedido']);
    }

    public function test_un_esquema_vacio_se_instala_aunque_queden_funciones(): void
    {
        $vacio = ['tablas' => [], 'enums' => [], 'vistas' => [], 'funciones' => [], 'triggers' => []];

        $this->assertTrue(EsquemaBase::sinInstalar($vacio));
        $this->assertTrue(EsquemaBase::sinInstalar(['funciones' => ['fn_pago_validar_monto']] + $vacio));
    }

    public function test_acepta_un_esquema_igual_y_detecta_uno_parcial_o_distinto(): void
    {
        $igual = EsquemaBase::esperado();
        $this->assertFalse(EsquemaBase::sinInstalar($igual));
        $this->assertSame([], EsquemaBase::diferencias($igual));

        $distinto = $igual;
        unset($distinto['tablas']['comprobante']);
        $distinto['tablas']['sede'][] = 'columna_extra';
        $distinto['enums']['rol_usuario'][] = 'otro';
        array_pop($distinto['triggers']);

        $this->assertFalse(EsquemaBase::sinInstalar($distinto));
        $this->assertSame([
            'sobra la columna sede.columna_extra',
            'falta la tabla comprobante',
            'el tipo rol_usuario falta o tiene otros valores',
            'falta (trigger): trg_pago_monto',
        ], EsquemaBase::diferencias($distinto));
    }
}
