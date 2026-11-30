<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\CategoriaDAO;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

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

    public function listarConProductos(?string $buscar = null, ?bool $activa = null): Collection
    {
        return Categoria::withCount('productos')
            // Se escapan % y _ para buscarlos como texto.
            ->when($buscar !== null, fn (Builder $consulta) => $consulta
                ->whereLike('nombre', '%'.addcslashes($buscar, '\\%_').'%'))
            ->when($activa !== null, fn (Builder $consulta) => $consulta->where('activa', $activa))
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    public function crear(array $datos, int $idActor): Categoria
    {
        return $this->guardar($idActor, fn () => Categoria::create($datos)->refresh());
    }

    public function actualizar(int $idCategoria, array $datos, int $idActor): Categoria
    {
        return $this->guardar($idActor, function () use ($idCategoria, $datos) {
            $categoria = Categoria::findOrFail($idCategoria);
            $categoria->update($datos);

            return $categoria->refresh();
        });
    }

    /** @param  Closure(): Categoria  $operacion */
    private function guardar(int $idActor, Closure $operacion): Categoria
    {
        try {
            return $this->transaccion($idActor, $operacion);
        } catch (UniqueConstraintViolationException $error) {
            // Aquí ya se hizo el rollback.
            throw NombreDuplicadoException::desdeRestriccion($error) ?? $error;
        }
    }
}
