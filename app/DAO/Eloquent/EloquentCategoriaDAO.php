<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\CategoriaDAO;
use App\Models\Categoria;
use Illuminate\Database\Eloquent\Collection;

class EloquentCategoriaDAO extends EloquentDAO implements CategoriaDAO
{
    public function buscar(int $idCategoria): ?Categoria
    {
        return Categoria::find($idCategoria);
    }

    public function listar(bool $soloActivas = false): Collection
    {
        return Categoria::query()
            ->when($soloActivas, fn ($consulta) => $consulta->where('activa', true))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    public function crear(array $datos): Categoria
    {
        return Categoria::create($datos)->refresh();
    }

    public function actualizar(int $idCategoria, array $datos): Categoria
    {
        $categoria = Categoria::findOrFail($idCategoria);
        $categoria->update($datos);

        return $categoria->refresh();
    }
}
