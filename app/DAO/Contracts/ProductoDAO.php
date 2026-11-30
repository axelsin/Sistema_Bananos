<?php

namespace App\DAO\Contracts;

use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Collection;

interface ProductoDAO
{
    public const MIMES_IMAGEN = ['image/jpeg', 'image/png', 'image/webp'];

    public function buscar(int $idProducto): ?Producto;

    /** @return Collection<int, Producto> */
    public function listar(?int $idCategoria = null): Collection;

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

    /** @param  array<string, mixed>  $datos */
    public function crear(array $datos): Producto;

    /** @param  array<string, mixed>  $datos */
    public function actualizar(int $idProducto, array $datos): Producto;
}
