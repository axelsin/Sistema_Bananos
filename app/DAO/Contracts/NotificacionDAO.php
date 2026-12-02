<?php

namespace App\DAO\Contracts;

use App\Models\Notificacion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface NotificacionDAO
{
    /** @return LengthAwarePaginator<int, Notificacion> */
    public function listarPorUsuario(int $idUsuario, int $porPagina = 20): LengthAwarePaginator;

    public function contarNoLeidas(int $idUsuario): int;

    /**
     * Las más recientes primero.
     *
     * @return Collection<int, Notificacion>
     */
    public function listarNoLeidas(int $idUsuario, int $limite = 10): Collection;

    /** Devuelve false si la notificación no es de ese usuario. */
    public function marcarLeida(int $idNotificacion, int $idUsuario): bool;

    /**
     * Crea un aviso dentro de la transacción de otro DAO. No se usa para los cambios de
     * estado del pedido: esos avisos los crean los triggers.
     */
    public function crear(int $idUsuario, ?int $idPedido, string $mensaje): void;
}
