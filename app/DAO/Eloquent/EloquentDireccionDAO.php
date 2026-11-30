<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\DireccionDAO;
use App\Models\Direccion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;

class EloquentDireccionDAO extends EloquentDAO implements DireccionDAO
{
    public function buscarDeUsuario(int $idDireccion, int $idUsuario): ?Direccion
    {
        return Direccion::where('id_usuario', $idUsuario)->find($idDireccion);
    }

    public function listarPorUsuario(int $idUsuario): Collection
    {
        return Direccion::where('id_usuario', $idUsuario)
            ->orderByDesc('principal')
            ->orderBy('id_direccion')
            ->get();
    }

    public function crear(int $idUsuario, array $datos, bool $principal = false): Direccion
    {
        return $this->transaccion($idUsuario, function () use ($idUsuario, $datos, $principal) {
            if ($principal) {
                // Bloquear al usuario evita que dos peticiones creen dos direcciones principales.
                Usuario::lockForUpdate()->findOrFail($idUsuario);
                Direccion::where('id_usuario', $idUsuario)->where('principal', true)->update(['principal' => false]);
            }

            $direccion = new Direccion($datos);
            $direccion->id_usuario = $idUsuario;
            $direccion->principal = $principal;
            $direccion->save();

            return $direccion->refresh();
        });
    }
}
