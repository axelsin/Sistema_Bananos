<?php

namespace App\DAO\Contracts;

use App\Exceptions\Inventario\OperacionInventarioInvalidaException;
use App\Exceptions\Inventario\StockInsuficienteException;
use App\Models\Inventario;
use Illuminate\Database\Eloquent\Collection;

/** Es el único DAO que cambia el stock. Cada cambio deja un movimiento en la misma transacción. */
interface InventarioDAO
{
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
}
