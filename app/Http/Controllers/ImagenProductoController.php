<?php

namespace App\Http\Controllers;

use App\DAO\Contracts\ProductoDAO;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ImagenProductoController extends Controller
{
    public function __construct(private ProductoDAO $productos) {}

    public function show(Request $request, int $idProducto): Response
    {
        $imagen = $this->productos->buscarImagen($idProducto);

        abort_if($imagen === null || ! in_array($imagen['mime'], ProductoDAO::MIMES_IMAGEN, true), 404);

        // La URL con "v" cambia con cada imagen, por eso se puede guardar en caché sin problema.
        $versionada = $request->query('v') === $imagen['hash'];

        $respuesta = response($imagen['contenido'], 200, [
            'Content-Type' => $imagen['mime'],
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $versionada ? 'public, max-age=31536000, immutable' : 'no-cache',
        ])->setEtag($imagen['hash']);

        // Si el navegador ya tiene esta imagen, responde 304 sin contenido.
        $respuesta->isNotModified($request);

        return $respuesta;
    }
}
