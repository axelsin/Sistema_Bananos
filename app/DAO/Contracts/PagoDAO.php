<?php

namespace App\DAO\Contracts;

use App\Models\Comprobante;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Pagos de los pedidos. Las operaciones de caja comprueban el rol y la sede con el pedido
 * ya bloqueado (403 si el rol no puede, 404 si es de otra sede). También comparan $intento
 * con el actual, para no decidir sobre datos que cambiaron.
 */
interface PagoDAO
{
    public function buscarPorPedido(int $idPedido): ?Pago;

    /** Pedido con su pago, su sede y su comprobante. Null si no es de ese usuario. */
    public function buscarPedidoDeCliente(int $idPedido, int $idUsuario): ?Pedido;

    /** Pago con su pedido y su historial. Null si el usuario no puede atenderlo. */
    public function buscarParaCaja(int $idPago, Usuario $actor): ?Pago;

    /**
     * Pedidos con su pago, o sin él si el cliente aún no lo registra. Caja solo ve su sede.
     *
     * @param  array{estado?: string|null, id_sede?: int|string|null}  $filtros
     * @return LengthAwarePaginator<int, Pedido>
     */
    public function listarParaCaja(Usuario $actor, array $filtros = [], int $porPagina = 20): LengthAwarePaginator;

    /** Indica si otro pago, de cualquier sede, usa el mismo número de operación. */
    public function tieneReferenciaRepetida(Pago $pago): bool;

    /**
     * Productos del pedido sin stock suficiente en su sede. No bloquea filas ni toma en
     * cuenta si algo se desactivó después de crear el pedido.
     *
     * @return list<array{id_producto: int, nombre: string, solicitado: int, disponible: int, motivo: string}>
     */
    public function consultarFaltantes(Pedido $pedido): array;

    /**
     * El cliente registra o corrige el pago de su pedido. Si repite los mismos datos, no cambia nada.
     *
     * @param  array{medio: string, tipo_comprobante: string, referencia?: string|null, doc_cliente?: string|null, razon_social?: string|null}  $datos
     */
    public function registrar(int $idPedido, int $idUsuario, array $datos): Pago;

    /**
     * Caja registra un cobro en efectivo o con tarjeta. Queda pendiente hasta confirmarlo.
     * $intento es 0 si el pedido aún no tiene pago.
     *
     * @param  array{medio: string, tipo_comprobante: string, doc_cliente?: string|null, razon_social?: string|null}  $datos
     */
    public function registrarCobro(int $idPedido, int $intento, array $datos, Usuario $actor): Pago;

    /**
     * Verifica el pago, descuenta el stock, pasa el pedido a "recibido" y emite el
     * comprobante. Si algo falla, se deshace todo. Si ya estaba confirmado, devuelve el
     * comprobante sin cambiar nada. $referencia es la del POS y solo se usa con tarjeta.
     */
    public function confirmar(int $idPago, int $intento, ?string $referencia, Usuario $actor): Comprobante;

    public function rechazar(int $idPago, int $intento, string $motivo, Usuario $actor): Pago;

    /**
     * El administrador registra la devolución completa de un dinero que ya devolvió fuera
     * de la aplicación, y el pedido se cancela. Sirve para un pago verificado de un pedido
     * "recibido", o para uno de Yape o Plin en revisión si el dinero llegó (abono_recibido).
     * Si ya estaba reembolsado, no cambia nada.
     *
     * @param  array{motivo: string, referencia?: string|null, abono_recibido?: bool}  $datos
     */
    public function reembolsar(int $idPago, int $intento, array $datos, Usuario $actor): Pago;
}
