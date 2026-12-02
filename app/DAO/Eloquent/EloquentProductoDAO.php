<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\InventarioDAO;
use App\DAO\Contracts\ProductoDAO;
use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Sede;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class EloquentProductoDAO extends EloquentDAO implements ProductoDAO
{
    private const POR_PAGINA = 20;

    public function __construct(private InventarioDAO $inventarios) {}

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

    public function paginar(
        ?string $buscar = null,
        ?int $idCategoria = null,
        ?bool $disponible = null,
        ?array $ids = null,
        int $pagina = 1,
    ): LengthAwarePaginator {
        return Producto::with('categoria')
            ->join('categoria', 'categoria.id_categoria', '=', 'producto.id_categoria')
            ->select('producto.*')
            // Se escapan % y _ para buscarlos como texto.
            ->when($buscar !== null, fn (Builder $consulta) => $consulta
                ->whereLike('producto.nombre', '%'.addcslashes($buscar, '\\%_').'%'))
            ->when($idCategoria !== null, fn (Builder $consulta) => $consulta->where('producto.id_categoria', $idCategoria))
            ->when($disponible !== null, fn (Builder $consulta) => $consulta->where('producto.disponible', $disponible))
            ->when($ids !== null, fn (Builder $consulta) => $consulta->whereKey($ids))
            ->orderBy('categoria.orden')
            ->orderBy('categoria.nombre')
            ->orderBy('producto.nombre')
            ->orderBy('producto.id_producto')
            ->paginate(self::POR_PAGINA, page: $pagina);
    }

    public function menuPorSede(int $idSede): Collection
    {
        return Categoria::query()
            ->whereExists($this->sedeActiva($idSede))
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
        return Producto::with('categoria')
            ->whereExists($this->sedeActiva($idSede))
            ->visibleEnMenu()
            ->withExists($this->disponibleEnSede($idSede))
            ->find($idProducto);
    }

    public function buscarImagen(int $idProducto): ?array
    {
        // Se lee en base64 porque PDO puede dañar los datos binarios.
        $imagen = DB::selectOne(
            "SELECT encode(contenido, 'base64') AS contenido, mime, hash FROM public.producto_imagen WHERE id_producto = ?",
            [$idProducto],
        );

        return $imagen === null ? null : [
            'contenido' => base64_decode($imagen->contenido),
            'mime' => $imagen->mime,
            'hash' => $imagen->hash,
        ];
    }

    public function crear(array $datos, int $idActor, ?array $imagen = null): Producto
    {
        return $this->guardar($idActor, function () use ($datos, $imagen) {
            $producto = Producto::create($datos);

            if ($imagen !== null) {
                $producto->imagen_url = $this->guardarImagen($producto->id_producto, $imagen);
                $producto->save();
            }

            $this->inventarios->crearFilas($producto->id_producto);

            return $producto->refresh();
        });
    }

    public function actualizar(
        int $idProducto,
        array $datos,
        int $idActor,
        ?array $imagen = null,
        bool $quitarImagen = false,
    ): Producto {
        return $this->guardar($idActor, function () use ($idProducto, $datos, $imagen, $quitarImagen) {
            // Evita que dos cambios mezclen la imagen de uno con la URL del otro.
            // NO KEY permite que se sigan creando pedidos con este producto.
            $producto = Producto::whereKey($idProducto)->lock('for no key update')->firstOrFail();
            $producto->fill($datos);

            if ($imagen !== null) {
                $producto->imagen_url = $this->guardarImagen($idProducto, $imagen);
            } elseif ($quitarImagen) {
                DB::delete('DELETE FROM public.producto_imagen WHERE id_producto = ?', [$idProducto]);
                $producto->imagen_url = null;
            }

            $producto->save();

            return $producto->refresh();
        });
    }

    /** @param  Closure(): Producto  $operacion */
    private function guardar(int $idActor, Closure $operacion): Producto
    {
        try {
            return $this->transaccion($idActor, $operacion);
        } catch (UniqueConstraintViolationException $error) {
            // Aquí ya se hizo el rollback.
            throw NombreDuplicadoException::desdeRestriccion($error) ?? $error;
        }
    }

    /**
     * @param  array{contenido:string,mime:string}  $imagen
     * @return string URL relativa; cambia con cada imagen
     */
    private function guardarImagen(int $idProducto, array $imagen): string
    {
        $hash = hash('sha256', $imagen['contenido']);

        // Se envía en base64 porque PDO puede dañar los datos binarios.
        DB::insert(
            "INSERT INTO public.producto_imagen (id_producto, contenido, mime, hash)
             VALUES (?, decode(?, 'base64'), ?, ?)
             ON CONFLICT (id_producto) DO UPDATE
             SET contenido = EXCLUDED.contenido, mime = EXCLUDED.mime, hash = EXCLUDED.hash",
            [$idProducto, base64_encode($imagen['contenido']), $imagen['mime'], $hash],
        );

        return route('productos.imagen', ['idProducto' => $idProducto, 'v' => $hash], false);
    }

    /**
     * Va dentro de la consulta de la carta para no hacer otra.
     *
     * @return Builder<Sede>
     */
    private function sedeActiva(int $idSede): Builder
    {
        return Sede::whereKey($idSede)->where('activa', true);
    }

    /** Solo indica si queda stock; la carta no muestra la cantidad exacta. */
    private function disponibleEnSede(int $idSede): array
    {
        return ['inventarios as disponible_en_sede' => fn (Builder $inventarios) => $inventarios
            ->where('id_sede', $idSede)
            ->where('stock', '>', 0)];
    }
}
