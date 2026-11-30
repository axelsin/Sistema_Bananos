<?php

namespace App\DAO\Contracts;

use App\Models\Sede;
use Illuminate\Database\Eloquent\Collection;

interface SedeDAO
{
    public function buscar(int $idSede): ?Sede;

    /** @return Collection<int, Sede> */
    public function listar(bool $soloActivas = false): Collection;
}
