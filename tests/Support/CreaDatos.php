<?php

namespace Tests\Support;

use App\Enums\Billetera;
use App\Enums\EstadoPago;
use App\Enums\EstadoPedido;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TipoEntrega;
use App\Models\Categoria;
use App\Models\DetallePedido;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\Usuario;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;

/** Datos mínimos para las pruebas con PostgreSQL (ver DatabaseTestCase). */
trait CreaDatos
{
    /** @param array<string, mixed> $datos */
    protected function crearSede(array $datos = []): Sede
    {
        return Sede::create($datos + ['nombre' => 'Sede '.Str::random(8), 'direccion' => 'Calle de prueba 123'])->refresh();
    }

    protected function crearUsuario(RolUsuario $rol = RolUsuario::Cliente, ?Sede $sede = null): Usuario
    {
        $usuario = new Usuario([
            'nombre' => 'Usuario de prueba',
            'correo' => Str::random(12).'@prueba.pe',
            'password_hash' => 'clave-de-prueba',
        ]);
        $usuario->rol = $rol;
        $usuario->id_sede = $sede?->id_sede;
        $usuario->save();

        return $usuario->refresh();
    }

    /** @param array<string, mixed> $datos */
    protected function crearProducto(string $precio = '8.00', array $datos = []): Producto
    {
        $categoria = Categoria::create(['nombre' => 'Categoría '.Str::random(8)]);

        return Producto::create($datos + [
            'id_categoria' => $categoria->id_categoria,
            'nombre' => 'Producto '.Str::random(8),
            'precio' => $precio,
        ])->refresh();
    }

    protected function crearPedido(
        TipoEntrega $tipo = TipoEntrega::Recojo,
        ?Sede $sede = null,
        ?Usuario $cliente = null,
        string $envio = '0.00',
    ): Pedido {
        $pedido = new Pedido([
            'tipo_entrega' => $tipo,
            'direccion_entrega' => $tipo === TipoEntrega::Domicilio ? 'Calle de prueba 456' : null,
        ]);
        $pedido->id_usuario = ($cliente ?? $this->crearUsuario())->id_usuario;
        $pedido->id_sede = ($sede ?? $this->crearSede())->id_sede;
        $pedido->costo_envio = $envio;
        $pedido->save();

        return $pedido->refresh();
    }

    protected function agregarLinea(Pedido $pedido, Producto $producto, int $cantidad = 1): DetallePedido
    {
        $linea = new DetallePedido(['id_producto' => $producto->id_producto, 'cantidad' => $cantidad]);
        $linea->id_pedido = $pedido->id_pedido;
        $linea->save();

        return $linea->refresh();
    }

    /** Pedido con una línea de S/ 8.00 y el total ya calculado. */
    protected function crearPedidoConLinea(TipoEntrega $tipo = TipoEntrega::Recojo): Pedido
    {
        $pedido = $this->crearPedido($tipo);
        $this->agregarLinea($pedido, $this->crearProducto());
        $this->forzarTotales();

        return $pedido->refresh();
    }

    /** @param array<string, mixed> $datos */
    protected function crearPago(Pedido $pedido, EstadoPago $estado = EstadoPago::Pendiente, array $datos = []): Pago
    {
        $pago = new Pago($datos + [
            'metodo' => MetodoPago::BilleteraDigital,
            'billetera' => Billetera::Yape,
            'referencia' => Str::upper(Str::random(10)),
        ]);
        $pago->id_pedido = $pedido->id_pedido;
        $pago->monto = $datos['monto'] ?? $pedido->total;
        $pago->estado = $estado;
        $pago->save();

        return $pago->refresh();
    }

    protected function cambiarEstado(Pedido $pedido, EstadoPedido ...$estados): Pedido
    {
        foreach ($estados as $estado) {
            $pedido->estado = $estado;
            $pedido->save();
            $pedido->refresh();
        }

        return $pedido;
    }

    /** Usa un savepoint: en PostgreSQL, un error anula el resto de la transacción. */
    protected function assertBaseRechaza(string $texto, Closure $operacion): void
    {
        try {
            DB::transaction($operacion);
        } catch (PDOException $error) {
            $this->assertStringContainsString($texto, $error->getMessage());

            return;
        }

        $this->fail("PostgreSQL debió rechazar la operación: {$texto}");
    }
}
