<?php

namespace Tests\Unit\Operaciones;

use App\DAO\Contracts\NotificacionDAO;
use App\DAO\Contracts\PedidoDAO;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** No usa la base de datos. */
class MetodosInternosTest extends TestCase
{
    /** @return array<string, array{Closure}> */
    public static function llamadas(): array
    {
        return [
            'marcarRecibido' => [fn () => app(PedidoDAO::class)->marcarRecibido(1, null)],
            'cancelarReembolsado' => [fn () => app(PedidoDAO::class)->cancelarReembolsado(1, 2, 'Motivo')],
            'crear notificación' => [fn () => app(NotificacionDAO::class)->crear(1, null, 'Aviso')],
        ];
    }

    #[DataProvider('llamadas')]
    public function test_exige_una_transaccion_abierta(Closure $llamada): void
    {
        $this->expectException(LogicException::class);
        $llamada();
    }
}
