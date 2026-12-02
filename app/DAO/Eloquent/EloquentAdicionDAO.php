<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\AdicionDAO;
use App\Models\Adicion;
use Illuminate\Database\Eloquent\Collection;

class EloquentAdicionDAO extends EloquentDAO implements AdicionDAO
{
    public function listarActivas(): Collection
    {
        return Adicion::where('activa', true)->orderBy('nombre')->get();
    }

    public function buscarActivas(array $ids): Collection
    {
        return Adicion::where('activa', true)->whereIn('id_adicion', $ids)->orderBy('nombre')->get();
    }
}
