<?php

namespace App\DAO\Contracts;

use App\Exceptions\Inventario\NombreDuplicadoException;
use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ProductoDAO
{
    public const MIMES_IMAGEN = ['image/jpeg', 'image/png', 'image/webp'];

    public function buscar(int $idProducto): ?Producto;

    /** @return Collection<int, Producto> */
    public function listar(?int $idCategoria = null): Collection;

    /**
     * Todos los productos, también los que no están disponibles, en el orden de la carta.
     *
     * @param  list<int>|null  $ids  null = sin filtrar; [] = ninguno
     * @return LengthAwarePaginator<int, Producto>
     */
    public function paginar(
        ?string $buscar = null,
        ?int $idCategoria = null,
        ?bool $disponible = null,
        ?array $ids = null,
        int $pagina = 1,
    ): LengthAwarePaginator;

    /**
     * Categorías visibles con sus productos. Cada producto trae disponible_en_sede (bool):
     * false significa agotado. Si la sede no existe o está inactiva, no hay carta.
     *
     * @return Collection<int, Categoria>
     */
    public function menuPorSede(int $idSede): Collection;

    /** Incluye la categoría y disponible_en_sede. Es null si no se muestra en esa sede. */
    public function buscarParaMenu(int $idProducto, int $idSede): ?Producto;

    /**
     * Es el único método que lee el contenido de la imagen; los listados solo usan imagen_url.
     *
     * @return array{contenido:string,mime:string,hash:string}|null
     */
    public function buscarImagen(int $idProducto): ?array;

    /**
     * Guarda en una sola transacción el producto, su imagen y sus filas de inventario con stock 0.
     *
     * @param  array<string, mixed>  $datos
     * @param  array{contenido:string,mime:string}|null  $imagen
     *
     * @throws NombreDuplicadoException
     */
    public function crear(array $datos, int $idActor, ?array $imagen = null): Producto;

    /**
     * No cambia el stock. Si hay una imagen nueva, reemplaza la anterior y se ignora $quitarImagen.
     *
     * @param  array<string, mixed>  $datos
     * @param  array{contenido:string,mime:string}|null  $imagen
     *
     * @throws NombreDuplicadoException
     */
    public function actualizar(
        int $idProducto,
        array $datos,
        int $idActor,
        ?array $imagen = null,
        bool $quitarImagen = false,
    ): Producto;
}
