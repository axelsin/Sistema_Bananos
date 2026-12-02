<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\SedeDAO;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;

class EloquentSedeDAO extends EloquentDAO implements SedeDAO
{
    public function buscar(int $idSede): ?Sede
    {
        return Sede::find($idSede);
    }

    public function listar(bool $soloActivas = false): Collection
    {
        return Sede::query()
            ->when($soloActivas, fn ($consulta) => $consulta->where('activa', true))
            ->orderBy('nombre')
            ->get();
    }
}
