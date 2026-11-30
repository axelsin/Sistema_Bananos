<?php

namespace App\Http\Controllers\Caja;

use App\DAO\Contracts\PagoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\EstadoPedido;
use App\Enums\MedioPago;
use App\Enums\RolUsuario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Facturacion\FiltroPagosRequest;
use App\Http\Requests\Facturacion\RechazarPagoRequest;
use App\Http\Requests\Facturacion\RegistrarCobroRequest;
use App\Http\Requests\Facturacion\VerificarPagoRequest;
use App\Models\Usuario;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Caja cobra y revisa los pagos de su sede. El administrador, los de todas. */
class PagoController extends Controller
{
    public function __construct(private readonly PagoDAO $pagos) {}

    public function index(FiltroPagosRequest $solicitud, #[CurrentUser] Usuario $usuario, SedeDAO $sedes): View
    {
        $filtros = $solicitud->validated();
        $esAdministrador = $usuario->rol === RolUsuario::Administrador;

        return view('caja.pagos.index', [
            'pedidos' => $this->pagos->listarParaCaja($usuario, $filtros),
            'filtros' => $filtros,
            'estados' => FiltroPagosRequest::ESTADOS,
            'sedes' => $esAdministrador ? $sedes->listar() : null,
        ]);
    }

    public function mostrar(#[CurrentUser] Usuario $usuario, int $idPago): View
    {
        $pago = $this->pagos->buscarParaCaja($idPago, $usuario) ?? abort(404);
        $pedido = $pago->pedido;

        return view('caja.pagos.mostrar', [
            'pago' => $pago,
            'pedido' => $pedido,
            'puedeRevisar' => $pago->sePuedeRevisar($pedido),
            'puedeCobrar' => $pedido->estado === EstadoPedido::PendientePago
                && $pago->sePuedeCambiar()
                && MedioPago::Efectivo->sirvePara($pedido->tipo_entrega),
            'puedeReembolsar' => $usuario->rol === RolUsuario::Administrador && $pago->sePuedeReembolsar($pedido),
            'referenciaRepetida' => $this->pagos->tieneReferenciaRepetida($pago),
        ]);
    }

    public function registrar(RegistrarCobroRequest $solicitud, #[CurrentUser] Usuario $usuario, int $idPedido): RedirectResponse
    {
        $datos = $solicitud->safe()->except('intento');
        $pago = $this->pagos->registrarCobro($idPedido, (int) $solicitud->validated('intento'), $datos, $usuario);

        return to_route('caja.pagos.mostrar', $pago->id_pago)
            ->with('success', 'Cobro registrado. Confírmalo cuando recibas el dinero.');
    }

    public function verificar(VerificarPagoRequest $solicitud, #[CurrentUser] Usuario $usuario, int $idPago): RedirectResponse
    {
        $comprobante = $this->pagos->confirmar(
            $idPago,
            (int) $solicitud->validated('intento'),
            $solicitud->validated('referencia'),
            $usuario,
        );

        return to_route('caja.pagos.mostrar', $idPago)
            ->with('success', "Pago confirmado. Comprobante de demostración: {$comprobante->codigo()}.");
    }

    public function rechazar(RechazarPagoRequest $solicitud, #[CurrentUser] Usuario $usuario, int $idPago): RedirectResponse
    {
        $this->pagos->rechazar(
            $idPago,
            (int) $solicitud->validated('intento'),
            $solicitud->validated('motivo'),
            $usuario,
        );

        return to_route('caja.pagos.mostrar', $idPago)->with('success', 'Pago rechazado. Avisamos al cliente.');
    }
}
