<?php

namespace App\Exceptions\Cliente;

use App\Exceptions\ReglaNegocioException;

/** El carrito no cumple una o varias reglas. El mensaje las muestra todas juntas. */
class CarritoException extends ReglaNegocioException
{
    /** @var list<string> */
    public readonly array $problemas;

    public function __construct(string ...$problemas)
    {
        $this->problemas = array_values($problemas);

        parent::__construct(implode(' ', $this->problemas));
    }
}
