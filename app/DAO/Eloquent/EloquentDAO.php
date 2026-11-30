<?php

namespace App\DAO\Eloquent;

use App\Exceptions\ReglaNegocioException;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDOException;

/**
 * Base de los DAO.
 *
 * Orden de bloqueo en todo el sistema:
 * carrito -> pedido -> pago -> inventario (por id_inventario) -> serie_comprobante.
 * Después de bloquear una fila hay que volver a comprobar su estado.
 */
abstract class EloquentDAO
{
    /**
     * Ejecuta la operación en una transacción e indica a los triggers quién la hace.
     *
     * Si un DAO llama a otro dentro de la transacción, ambos deben recibir el mismo
     * $idActor (null = el sistema). Sirve para el historial; no reemplaza los permisos.
     *
     * No captures un error de PostgreSQL dentro de $operacion para continuar: la
     * transacción ya quedó anulada. Con $intentos > 1, la operación puede repetirse,
     * así que no debe escribir archivos ni llamar a otros servicios.
     *
     * @template T
     *
     * @param  Closure(): T  $operacion
     * @return T
     */
    protected function transaccion(?int $idActor, Closure $operacion, int $intentos = 1): mixed
    {
        try {
            return DB::transaction(function () use ($idActor, $operacion) {
                // Con true, el valor solo dura esta transacción y no pasa a otras
                // peticiones que usen la misma conexión del pooler.
                DB::select("select set_config('bananos.id_usuario', ?, true)", [(string) $idActor]);

                return $operacion();
            }, $intentos);
        } catch (PDOException $error) {
            // También llegan aquí los errores de los triggers que se ejecutan en el COMMIT.
            throw ReglaNegocioException::desdeBaseDeDatos($error) ?? $error;
        }
    }

    /** Para métodos que deben formar parte de la transacción de otro DAO. */
    protected function exigirTransaccion(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Este método debe llamarse dentro de una transacción.');
        }
    }
}
