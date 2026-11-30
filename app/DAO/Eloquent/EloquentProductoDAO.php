<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\ProductoDAO;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentProductoDAO extends EloquentDAO implements ProductoDAO
{
    public function buscar(int $idProducto): ?Producto
    {
        return Producto::with('categoria')->find($idProducto);
    }

    public function listar(?int $idCategoria = null): Collection
    {
        return Producto::with('categoria')
            ->when($idCategoria !== null, fn ($consulta) => $consulta->where('id_categoria', $idCategoria))
            ->orderBy('nombre')
            ->get();
    }

    public function menuPorSede(int $idSede): Collection
    {
        if (! $this->sedeActiva($idSede)) {
            return new Collection;
        }

        return Categoria::query()
            ->whereHas('productos', fn (Builder $productos) => $productos->visibleEnMenu())
            ->with(['productos' => fn ($productos) => $productos
                ->visibleEnMenu()
                ->withExists($this->disponibleEnSede($idSede))
                ->orderBy('nombre')
                ->orderBy('id_producto')])
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get();
    }

    public function buscarParaMenu(int $idProducto, int $idSede): ?Producto
    {
        if (! $this->sedeActiva($idSede)) {
            return null;
        }

        return Producto::with('categoria')
            ->visibleEnMenu()
            ->withExists($this->disponibleEnSede($idSede))
            ->find($idProducto);
    }

    public function buscarImagen(int $idProducto): ?array
    {
        // Se lee en base64 porque PDO puede dañar los datos binarios.
        $imagen = DB::selectOne(
            "SELECT encode(contenido, 'base64') AS contenido, mime, hash FROM bananos.producto_imagen WHERE id_producto = ?",
            [$idProducto],
        );

        return $imagen === null ? null : [
            'contenido' => base64_decode($imagen->contenido),
            'mime' => $imagen->mime,
            'hash' => $imagen->hash,
        ];
    }

    public function crear(array $datos): Producto
    {
        return Producto::create($datos)->refresh();
    }

    public function actualizar(int $idProducto, array $datos): Producto
    {
        $producto = Producto::findOrFail($idProducto);
        $producto->update($datos);

        return $producto->refresh();
    }

    private function sedeActiva(int $idSede): bool
    {
        return Sede::whereKey($idSede)->where('activa', true)->exists();
    }

    /** Solo indica si queda stock; la carta no muestra la cantidad exacta. */
    private function disponibleEnSede(int $idSede): array
    {
        return ['inventarios as disponible_en_sede' => fn (Builder $inventarios) => $inventarios
            ->where('id_sede', $idSede)
            ->where('stock', '>', 0)];
    }
}
