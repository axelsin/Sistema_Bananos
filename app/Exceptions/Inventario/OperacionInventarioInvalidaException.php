<?php

namespace App\Exceptions\Inventario;

use App\Exceptions\ReglaNegocioException;

/** La operación no se puede aplicar al inventario, por ejemplo, por el estado del pedido. */
class OperacionInventarioInvalidaException extends ReglaNegocioException {}
