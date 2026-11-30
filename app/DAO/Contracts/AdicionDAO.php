<?php

namespace App\DAO\Contracts;

use App\Models\Adicion;
use Illuminate\Database\Eloquent\Collection;

interface AdicionDAO
{
    /** @return Collection<int, Adicion> */
    public function listarActivas(): Collection;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Adicion>
     */
    public function buscarActivas(array $ids): Collection;
}
