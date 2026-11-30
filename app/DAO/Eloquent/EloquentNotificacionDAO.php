<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\NotificacionDAO;
use App\Models\Notificacion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentNotificacionDAO extends EloquentDAO implements NotificacionDAO
{
    public function listarPorUsuario(int $idUsuario, int $porPagina = 20): LengthAwarePaginator
    {
        return Notificacion::where('id_usuario', $idUsuario)
            ->orderByDesc('id_notificacion')
            ->paginate($porPagina);
    }

    public function marcarLeida(int $idNotificacion, int $idUsuario): bool
    {
        return Notificacion::where('id_notificacion', $idNotificacion)
            ->where('id_usuario', $idUsuario)
            ->update(['leida' => true]) > 0;
    }
}
