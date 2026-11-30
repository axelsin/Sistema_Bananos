<?php

namespace App\DAO\DTO;

use App\Enums\EstadoPedido;
use App\Models\Pedido;
use DateTimeInterface;

/** Paso de la línea de tiempo que ve el cliente. Nunca incluye datos del personal. */
final readonly class PasoPedido
{
    private function __construct(
        public EstadoPedido $estado,
        public ?DateTimeInterface $fecha,
        public bool $hecho,
        public bool $actual,
    ) {}

    /**
     * Los pasos hechos salen del historial. Después van los que faltan según el tipo de
     * entrega; si el pedido terminó o se canceló, no falta ninguno.
     *
     * @return list<self>
     */
    public static function lineaDeTiempo(Pedido $pedido): array
    {
        $historial = $pedido->historial->sortBy('id_historial')->values();
        $ultimo = $historial->count() - 1;

        $pasos = $historial
            ->map(fn ($cambio, int $i) => new self($cambio->estado_nuevo, $cambio->fecha_cambio, true, $i === $ultimo))
            ->all();

        $estado = $pedido->estado;
        while ($estado = self::siguiente($estado, $pedido)) {
            $pasos[] = new self($estado, null, false, false);
        }

        return $pasos;
    }

    public function situacion(): string
    {
        return match (true) {
            $this->actual => 'Estado actual',
            $this->hecho => 'Completado',
            default => 'Pendiente',
        };
    }

    private static function siguiente(EstadoPedido $estado, Pedido $pedido): ?EstadoPedido
    {
        foreach ($estado->siguientes($pedido->tipo_entrega) as $siguiente) {
            if ($siguiente !== EstadoPedido::Cancelado) {
                return $siguiente;
            }
        }

        return null;
    }
}
