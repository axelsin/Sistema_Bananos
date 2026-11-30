<?php

namespace App\Http\Controllers\Admin;

use App\DAO\Contracts\PagoDAO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facturacion\ReembolsarPagoRequest;
use App\Models\Usuario;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

/** Registra un dinero que ya se devolvió fuera de la aplicación. */
class ReembolsoController extends Controller
{
    public function store(ReembolsarPagoRequest $solicitud, PagoDAO $pagos, #[CurrentUser] Usuario $usuario, int $idPago): RedirectResponse
    {
        $pagos->reembolsar($idPago, (int) $solicitud->validated('intento'), [
            'motivo' => $solicitud->validated('motivo'),
            'referencia' => $solicitud->validated('referencia'),
            'abono_recibido' => $solicitud->boolean('abono_recibido'),
        ], $usuario);

        return to_route('caja.pagos.mostrar', $idPago)->with('success', 'Devolución registrada. El pedido se canceló.');
    }
}
