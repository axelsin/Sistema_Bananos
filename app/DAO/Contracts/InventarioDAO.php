<?php

namespace App\DAO\Contracts;

use App\Enums\TipoMovimientoInventario;
use App\Exceptions\Inventario\InventarioDesactualizadoException;
use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\Inventario;
use App\Models\MovimientoInventario;
use Illuminate\Database\Eloquent\Collection;

/** Es el único DAO que cambia el stock. Cada cambio deja un movimiento en la misma transacción. */
interface InventarioDAO
{
    /** Igual que en la tabla. Se usa cuando falta la fila. */
    public const MINIMO_POR_DEFECTO = 5;

    /** Si no existe la fila (null), el stock es 0. */
    public function buscar(int $idSede, int $idProducto): ?Inventario;

    /**
     * Solo incluye los productos que ya tienen fila en esa sede.
     *
     * @return Collection<int, Inventario>
     */
    public function listarPorSede(int $idSede): Collection;

    /**
     * Revisa si se pueden pedir estos productos. No bloquea filas ni reserva stock.
     * [] significa que todo está disponible.
     *
     * Motivos: sede_inactiva, producto_no_disponible y stock_insuficiente. Un producto
     * aparece una vez por cada motivo. En los dos primeros, "disponible" es 0.
     *
     * @param  array<int,int>  $cantidades  id_producto => total de unidades de todas sus líneas
     * @return list<array{id_producto:int,nombre:string,solicitado:int,disponible:int,motivo:string}>
     *
     * @throws OperacionInventarioInvalidaException si no hay productos o una cantidad no es positiva
     */
    public function consultarFaltantes(int $idSede, array $cantidades): array;

    /**
     * Descuenta el stock de un pedido pendiente de pago. Requiere una transacción abierta
     * y va antes de cambiar el estado. Solo revisa el stock, no si el producto sigue en la carta.
     * Si lanza una excepción, hay que deshacer la transacción y capturarla después.
     *
     * @return bool false si ya se había descontado
     *
     * @throws StockInsuficienteException con todos los faltantes; no se descontó nada
     * @throws OperacionInventarioInvalidaException
     */
    public function descontarPorPedido(int $idPedido, ?int $idActor): bool;

    /**
     * Devuelve una sola vez lo que se descontó. Requiere una transacción abierta
     * y va antes de cancelar el pedido.
     *
     * @return bool false si no hay nada que devolver
     *
     * @throws OperacionInventarioInvalidaException
     */
    public function devolverPorPedido(int $idPedido, ?int $idActor): bool;

    /**
     * Todos los productos en esa sede, por id_producto. Si falta la fila, el stock es 0.
     *
     * @return array<int, array{stock:int,stock_minimo:int}>
     */
    public function listarExistencias(int $idSede): array;

    /**
     * Productos de la carta agotados o con stock bajo en las sedes activas.
     *
     * @return list<array{id_sede:int,sede:string,id_producto:int,nombre:string,stock:int,stock_minimo:int}>
     */
    public function listarAlertas(): array;

    /** Crea las filas de un producto nuevo, con stock 0 en cada sede. Requiere una transacción abierta. */
    public function crearFilas(int $idProducto): void;

    /**
     * Carga el primer stock. No hace nada si ya hay stock o movimientos.
     * El mínimo solo se usa si hay que crear la fila.
     */
    public function registrarInicial(int $idSede, int $idProducto, int $stock, int $minimo, string $motivo): bool;

    /**
     * Suma una reposición o resta una merma. Si la clave ya se usó para lo mismo, no
     * repite el cambio y devuelve el movimiento anterior (con wasRecentlyCreated = false).
     *
     * @throws StockInsuficienteException si la merma es mayor que el stock
     * @throws OperacionInventarioInvalidaException si la clave se usó para otra operación
     */
    public function registrarMovimiento(
        int $idSede,
        int $idProducto,
        TipoMovimientoInventario $tipo,
        int $unidades,
        string $motivo,
        string $claveOperacion,
        int $idActor,
    ): MovimientoInventario;

    /**
     * Registra la diferencia con un conteo físico. Con una clave repetida, hace lo mismo
     * que registrarMovimiento().
     *
     * @return MovimientoInventario|null null si no hay diferencia
     *
     * @throws InventarioDesactualizadoException si el stock ya no es el esperado
     * @throws OperacionInventarioInvalidaException si la clave se usó para otra operación
     */
    public function registrarConteo(
        int $idSede,
        int $idProducto,
        int $stockContado,
        int $stockEsperado,
        string $motivo,
        string $claveOperacion,
        int $idActor,
    ): ?MovimientoInventario;

    /** Solo cambia el mínimo, nunca el stock. */
    public function actualizarMinimo(int $idSede, int $idProducto, int $minimo, int $idActor): void;
}
