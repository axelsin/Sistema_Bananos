<?php

namespace App\DAO\Contracts;

use App\Models\Notificacion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface NotificacionDAO
{
    /** @return LengthAwarePaginator<int, Notificacion> */
    public function listarPorUsuario(int $idUsuario, int $porPagina = 20): LengthAwarePaginator;

    /** Devuelve false si la notificación no es de ese usuario. */
    public function marcarLeida(int $idNotificacion, int $idUsuario): bool;
}
