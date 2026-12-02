<?php

namespace App\DAO\Contracts;

use App\DTO\ResumenCarrito;
use App\Models\Carrito;
use App\Models\DetalleCarrito;
use App\Models\Pedido;

interface CarritoDAO
{
    /** Incluye la sede, los productos y las adiciones. */
    public function buscarActivo(int $idUsuario): ?Carrito;

    /** Carrito activo solo con su sede, para las pantallas que no muestran sus productos. */
    public function buscarActivoConSede(int $idUsuario): ?Carrito;

    /**
     * Precios actuales y problemas del carrito, sin bloquear nada.
     * El carrito debe venir con su sede, sus productos y sus adiciones.
     */
    public function resumir(Carrito $carrito): ResumenCarrito;

    /** Crea el carrito activo si no existe. Al cambiar de sede se conservan las líneas. */
    public function elegirSede(int $idUsuario, int $idSede): Carrito;

    /**
     * Si ya hay una línea igual, suma la cantidad. No usa precios enviados por el navegador.
     *
     * @param  array<string, mixed>  $datos
     */
    public function agregar(int $idUsuario, array $datos): DetalleCarrito;

    /** Responde 404 si la línea no está en el carrito activo del usuario. */
    public function actualizarCantidad(int $idUsuario, int $idDetalle, int $cantidad): DetalleCarrito;

    /** Responde 404 si la línea no está en el carrito activo del usuario. */
    public function quitar(int $idUsuario, int $idDetalle): void;

    /**
     * Crea el pedido, pendiente de pago, a partir del carrito. Si ese carrito ya se
     * confirmó, devuelve el mismo pedido. No crea el pago ni reserva stock.
     *
     * @param  array<string, mixed>  $datos
     */
    public function confirmar(int $idUsuario, int $idCarrito, array $datos): Pedido;
}
