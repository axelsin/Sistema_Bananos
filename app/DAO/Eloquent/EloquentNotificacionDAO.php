<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\NotificacionDAO;
use App\Enums\CanalNotificacion;
use App\Models\Notificacion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class EloquentNotificacionDAO extends EloquentDAO implements NotificacionDAO
{
    /** Tamaño de notificacion.mensaje. */
    private const MAXIMO_MENSAJE = 250;

    public function listarPorUsuario(int $idUsuario, int $porPagina = 20): LengthAwarePaginator
    {
        return Notificacion::where('id_usuario', $idUsuario)
            ->orderByDesc('id_notificacion')
            ->paginate($porPagina);
    }

    public function contarNoLeidas(int $idUsuario): int
    {
        return Notificacion::where('id_usuario', $idUsuario)->where('leida', false)->count();
    }

    public function listarNoLeidas(int $idUsuario, int $limite = 10): Collection
    {
        return Notificacion::where('id_usuario', $idUsuario)
            ->where('leida', false)
            ->orderByDesc('id_notificacion')
            ->limit($limite)
            ->get();
    }

    public function marcarLeida(int $idNotificacion, int $idUsuario): bool
    {
        return Notificacion::where('id_notificacion', $idNotificacion)
            ->where('id_usuario', $idUsuario)
            ->update(['leida' => true]) > 0;
    }

    public function crear(int $idUsuario, ?int $idPedido, string $mensaje): void
    {
        $this->exigirTransaccion();

        $notificacion = new Notificacion;
        $notificacion->id_usuario = $idUsuario;
        $notificacion->id_pedido = $idPedido;
        $notificacion->canal = CanalNotificacion::Sistema;
        $notificacion->mensaje = Str::substr($mensaje, 0, self::MAXIMO_MENSAJE);
        $notificacion->save();
    }
}
