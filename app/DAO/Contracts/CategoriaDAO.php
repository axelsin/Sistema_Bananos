<?php

namespace App\DAO\Contracts;

use App\Models\Categoria;
use Illuminate\Database\Eloquent\Collection;

interface CategoriaDAO
{
    public function buscar(int $idCategoria): ?Categoria;

    /** @return Collection<int, Categoria> */
    public function listar(bool $soloActivas = false): Collection;

    /** @param  array<string, mixed>  $datos */
    public function crear(array $datos): Categoria;

    /** @param  array<string, mixed>  $datos */
    public function actualizar(int $idCategoria, array $datos): Categoria;
}
