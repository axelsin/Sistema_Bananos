<?php

namespace Tests\Unit\Cliente;

use App\DTO\ResumenCarrito;
use App\Models\DetalleCarrito;
use Tests\Feature\Cliente\CreaCarritoEnMemoria;
use Tests\TestCase;

/** No usa la base de datos. */
class ResumenCarritoTest extends TestCase
{
    use CreaCarritoEnMemoria;

    public function test_el_precio_suma_las_adiciones_sin_perder_centimos(): void
    {
        $producto = $this->productoEnMemoria();
        $carrito = $this->carritoEnMemoria($this->sedeEnMemoria(), [
            $this->lineaEnMemoria(1, $producto, 3, [
                $this->adicionEnMemoria(1, '1.10'), $this->adicionEnMemoria(2, '0.05'),
            ]),
            $this->lineaEnMemoria(2, $producto, 1),
        ]);

        $resumen = ResumenCarrito::crear($carrito, []);

        $this->assertSame(['9.25', '8.10'], array_column($resumen->lineas, 'precio_unitario'));
        $this->assertSame(['27.75', '8.10'], array_column($resumen->lineas, 'subtotal'));
        $this->assertSame('35.85', $resumen->subtotal);
        $this->assertTrue($resumen->puedeConfirmarse());
        $this->assertSame([5 => 4], ResumenCarrito::cantidades($carrito->detalles));
    }

    public function test_reune_todos_los_problemas_y_los_marca_en_cada_linea(): void
    {
        $jugo = $this->productoEnMemoria();
        $sinAdiciones = $this->productoEnMemoria([
            'id_producto' => 6, 'nombre' => 'Ensalada', 'permite_azucar' => false, 'permite_adiciones' => false,
        ]);
        $carrito = $this->carritoEnMemoria($this->sedeEnMemoria(), [
            $this->lineaEnMemoria(1, $jugo, 3),
            $this->lineaEnMemoria(2, $jugo, 2),
            $this->lineaEnMemoria(3, $sinAdiciones, 1, [$this->adicionEnMemoria(9, '1.00', activa: false)]),
        ]);

        $resumen = ResumenCarrito::crear($carrito, [
            $this->faltante(5, 'Jugo de prueba', 5, 4, 'stock_insuficiente'),
            $this->faltante(6, 'Ensalada', 1, 0, 'producto_no_disponible'),
            $this->faltante(6, 'Ensalada', 1, 0, 'stock_insuficiente'),
        ]);

        $stock = 'De Jugo de prueba solo quedan 4 y pides 5.';
        $ensalada = [
            'Ensalada no permite adiciones.',
            'La adición Adición 9 ya no está disponible.',
            'Ensalada ya no está en la carta.',
            'Ensalada está agotado en esta sede.',
        ];
        $this->assertSame([[$stock], [$stock], $ensalada], array_column($resumen->lineas, 'problemas'));
        $this->assertSame([$stock, ...$ensalada], $resumen->problemas);
        $this->assertFalse($resumen->puedeConfirmarse());
    }

    public function test_un_carrito_vacio_no_se_puede_confirmar(): void
    {
        $resumen = ResumenCarrito::crear($this->carritoEnMemoria($this->sedeEnMemoria()), []);

        $this->assertSame('0.00', $resumen->subtotal);
        $this->assertFalse($resumen->puedeConfirmarse());
    }

    public function test_exige_lo_que_el_producto_permite_y_rechaza_lo_demas(): void
    {
        $bebida = $this->productoEnMemoria(['permite_leche' => true]);
        $this->assertCount(2, $this->personalizacion()->problemasPara($bebida));
        $this->assertSame([], $this->personalizacion(nivel_azucar: 'poca', tipo_leche: 'entera')->problemasPara($bebida));

        $simple = $this->productoEnMemoria(['permite_azucar' => false, 'permite_adiciones' => false]);
        $this->assertSame([], $this->personalizacion()->problemasPara($simple));
        $this->assertCount(3, $this->personalizacion(
            nivel_azucar: 'poca', tipo_leche: 'entera', adiciones: ['1'],
        )->problemasPara($simple));
    }

    public function test_la_misma_personalizacion_tiene_la_misma_clave(): void
    {
        $una = $this->personalizacion(nivel_azucar: 'poca', adiciones: ['2', '1'], observacion: '  Sin   HIELO ');
        $otra = $this->personalizacion(nivel_azucar: 'poca', adiciones: [1, 2], observacion: 'sin hielo');

        $this->assertSame('Sin HIELO', $una->observacion);
        $this->assertSame($una->clave(), $otra->clave());
        $this->assertSame(
            DetalleCarrito::clavePersonalizacion($una->azucar, null, [1, 2], 'sin hielo'),
            $una->clave(),
        );
        $this->assertNotSame($una->clave(), $this->personalizacion(nivel_azucar: 'extra', adiciones: [1, 2])->clave());
    }

    /** @return array{id_producto: int, nombre: string, solicitado: int, disponible: int, motivo: string} */
    private function faltante(int $id, string $nombre, int $solicitado, int $disponible, string $motivo): array
    {
        return ['id_producto' => $id] + compact('nombre', 'solicitado', 'disponible', 'motivo');
    }
}
