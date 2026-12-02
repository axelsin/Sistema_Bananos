<?php

namespace App\DAO\Contracts;

use App\DAO\DTO\RangoFechas;
use App\Enums\EstadoPedido;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Las consultas de una sede y las de todas son métodos distintos: así, una sede vacía
 * nunca significa "todas". Los métodos globales son solo para el administrador.
 */
interface PedidoDAO
{
    /** No comprueba quién es el dueño: solo para personal autorizado. */
    public function buscar(int $idPedido): ?Pedido;

    /** Devuelve null si el pedido no es de ese usuario. No carga datos del personal. */
    public function buscarDeUsuario(int $idPedido, int $idUsuario): ?Pedido;

    /** Igual que buscarDeUsuario, pero solo con el estado del pedido y del pago. */
    public function buscarEstadoDeUsuario(int $idPedido, int $idUsuario): ?Pedido;

    /**
     * Pedidos pagados que están recibidos, en preparación o listos, por orden de
     * confirmación del pago. No incluye datos de contacto.
     *
     * @return Collection<int, Pedido>
     */
    public function listarParaCocina(int $idSede): Collection;

    /**
     * Pedidos a domicilio listos que nadie ha tomado.
     *
     * @return Collection<int, Pedido>
     */
    public function listarPorRepartir(int $idSede): Collection;

    /**
     * Pedidos que lleva el repartidor y los que entregó en ese rango.
     *
     * @return Collection<int, Pedido>
     */
    public function listarDeRepartidor(int $idRepartidor, int $idSede, RangoFechas $entregados): Collection;

    /**
     * Sin estado, lista los pedidos en curso (ni entregados ni cancelados).
     *
     * @return LengthAwarePaginator<int, Pedido>
     */
    public function listarGestionDeSede(int $idSede, ?EstadoPedido $estado, int $porPagina = 20): LengthAwarePaginator;

    /**
     * Igual que listarGestionDeSede, pero con todas las sedes.
     *
     * @return LengthAwarePaginator<int, Pedido>
     */
    public function listarGestionGlobal(?EstadoPedido $estado, int $porPagina = 20): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, Pedido> */
    public function historialDeUsuario(int $idUsuario, RangoFechas $rango, int $porPagina = 10): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, Pedido> */
    public function historialDeUsuarioEnSede(int $idUsuario, int $idSede, RangoFechas $rango, int $porPagina = 10): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, Pedido> */
    public function historialDeSede(int $idSede, RangoFechas $rango, int $porPagina = 20): LengthAwarePaginator;

    /** @return LengthAwarePaginator<int, Pedido> */
    public function historialGlobal(RangoFechas $rango, int $porPagina = 20): LengthAwarePaginator;

    /**
     * Pasa el pedido a preparación, listo, en camino o entregado. Los permisos se
     * comprueban con la fila bloqueada. Falla si el estado ya no es $actual.
     */
    public function cambiarEstado(int $idPedido, EstadoPedido $actual, EstadoPedido $nuevo, Usuario $actor): Pedido;

    /** Cancela un pedido sin pagar, si no hay un pago electrónico en revisión. */
    public function cancelarPendiente(int $idPedido, ?string $motivo, Usuario $actor): Pedido;

    /**
     * Pasa el pedido de pendiente_pago a recibido. Solo lo llama PagoDAO, dentro de su
     * transacción y después de verificar el pago. No cambia el stock.
     */
    public function marcarRecibido(int $idPedido, ?int $idActor): Pedido;

    /**
     * Cancela un pedido pendiente de pago o recibido. Solo lo llama PagoDAO, dentro de su
     * transacción y después de registrar el reembolso. No cambia el stock.
     */
    public function cancelarReembolsado(int $idPedido, int $idActor, string $motivo): Pedido;
}
