<?php

namespace App\DAO\Contracts;

use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use Illuminate\Database\Eloquent\Collection;

interface CategoriaDAO
{
    public function buscar(int $idCategoria): ?Categoria;

    /** @return Collection<int, Categoria> */
    public function listar(bool $soloActivas = false): Collection;

    /**
     * Todas las categorías, también las inactivas. Cada una trae productos_count.
     *
     * @return Collection<int, Categoria>
     */
    public function listarConProductos(?string $buscar = null, ?bool $activa = null): Collection;

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws NombreDuplicadoException
     */
    public function crear(array $datos, int $idActor): Categoria;

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws NombreDuplicadoException
     */
    public function actualizar(int $idCategoria, array $datos, int $idActor): Categoria;
}
