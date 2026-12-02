<?php

namespace App\DAO\Eloquent\Concerns;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

trait CargaUsuarios
{
    /**
     * Carga en una sola consulta las relaciones que apuntan a "usuario". Con with(),
     * cada relación haría su propia consulta.
     *
     * @param  list<array{Model, string, string}>  $relaciones  [modelo, relación, clave foránea]
     */
    private function cargarUsuarios(array $relaciones): void
    {
        $ids = array_unique(array_filter(array_map(
            fn (array $relacion) => $relacion[0]->getAttribute($relacion[2]),
            $relaciones,
        )));
        $usuarios = $ids === [] ? collect() : Usuario::findMany($ids)->keyBy('id_usuario');

        foreach ($relaciones as [$modelo, $relacion, $clave]) {
            $modelo->setRelation($relacion, $usuarios->get($modelo->getAttribute($clave)));
        }
    }
}
