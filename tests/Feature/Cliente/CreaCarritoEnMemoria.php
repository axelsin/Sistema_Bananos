<?php

namespace Tests\Feature\Cliente;

use App\DTO\Personalizacion;
use App\Enums\NivelAzucar;
use App\Models\Adicion;
use App\Models\Carrito;
use App\Models\DetalleCarrito;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Modelos sin guardar, para probar pantallas y cálculos sin una base de datos. */
trait CreaCarritoEnMemoria
{
    protected function sedeEnMemoria(int $id = 3, bool $activa = true): Sede
    {
        return $this->modelo(new Sede, [
            'id_sede' => $id, 'nombre' => "Sede {$id}", 'direccion' => 'Calle de prueba 123',
            'distrito' => null, 'activa' => $activa, 'tarifa_envio' => '4.50',
        ]);
    }

    /** @param array<string, mixed> $datos */
    protected function productoEnMemoria(array $datos = []): Producto
    {
        return $this->modelo(new Producto, $datos + [
            'id_producto' => 5, 'id_categoria' => 2, 'nombre' => 'Jugo de prueba', 'descripcion' => null,
            'precio' => '8.10', 'disponible' => true, 'disponible_en_sede' => true,
            'permite_azucar' => true, 'permite_leche' => false, 'permite_adiciones' => true,
        ]);
    }

    protected function adicionEnMemoria(int $id, string $precio, bool $activa = true): Adicion
    {
        return $this->modelo(new Adicion, [
            'id_adicion' => $id, 'nombre' => "Adición {$id}", 'precio' => $precio, 'activa' => $activa,
        ]);
    }

    /** @param list<Adicion> $adiciones */
    protected function lineaEnMemoria(int $id, Producto $producto, int $cantidad, array $adiciones = []): DetalleCarrito
    {
        $linea = $this->modelo(new DetalleCarrito, [
            'id_detalle_carrito' => $id, 'id_producto' => $producto->id_producto, 'cantidad' => $cantidad,
            'nivel_azucar' => $producto->permite_azucar ? NivelAzucar::Poca : null,
            'tipo_leche' => null, 'observacion' => null,
        ]);
        $linea->setRelation('producto', $producto);
        $linea->setRelation('adiciones', new Collection($adiciones));

        return $linea;
    }

    /** @param list<DetalleCarrito> $lineas */
    protected function carritoEnMemoria(?Sede $sede, array $lineas = []): Carrito
    {
        $carrito = $this->modelo(new Carrito, [
            'id_carrito' => 7, 'id_usuario' => 1, 'id_sede' => $sede?->id_sede, 'activo' => true,
        ]);
        $carrito->setRelation('sede', $sede);
        $carrito->setRelation('detalles', new Collection($lineas));

        return $carrito;
    }

    protected function personalizacion(mixed ...$datos): Personalizacion
    {
        return Personalizacion::desdeDatos($datos);
    }

    /**
     * @template T of Model
     *
     * @param  T  $modelo
     * @param  array<string, mixed>  $datos
     * @return T
     */
    private function modelo(Model $modelo, array $datos): Model
    {
        $modelo->forceFill($datos);
        $modelo->exists = true;

        return $modelo->syncOriginal();
    }
}
