<?php

namespace App\Http\Controllers\Gestion;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\EstadoPedido;
use App\Enums\RolUsuario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operaciones\CancelarPedidoRequest;
use App\Http\Requests\Operaciones\FiltroGestionRequest;
use App\Models\Pedido;
use App\Policies\PedidoPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** A01: pedidos que gestionan caja (su sede) y el administrador (todas). */
class PedidoController extends Controller
{
    public function __construct(
        private readonly PedidoDAO $pedidos,
        private readonly SedeDAO $sedes,
    ) {}

    public function index(FiltroGestionRequest $request): View
    {
        return view('gestion.pedidos.index', [
            'pedidos' => $this->listar($request),
            'sedes' => $request->user()->rol === RolUsuario::Administrador ? $this->sedes->listar() : null,
            'estados' => EstadoPedido::cases(),
            'filtros' => $request->validated(),
        ]);
    }

    /** Parte de la pantalla que se actualiza sola. */
    public function tabla(FiltroGestionRequest $request): View
    {
        return view('gestion.pedidos._tabla', ['pedidos' => $this->listar($request)]);
    }

    public function show(int $idPedido): View
    {
        $pedido = $this->pedidos->buscar($idPedido);
        abort_if($pedido === null, 404);
        Gate::authorize('gestionar', $pedido);

        return view('gestion.pedidos.show', [
            'pedido' => $pedido,
            'pagoEnRevision' => PedidoPolicy::pagoEnRevision($pedido->pago),
        ]);
    }

    public function cancelar(CancelarPedidoRequest $request, int $idPedido): RedirectResponse
    {
        $this->pedidos->cancelarPendiente($idPedido, $request->validated('motivo'), $request->user());

        return to_route('gestion.pedidos.show', ['idPedido' => $idPedido])
            ->with('success', "El pedido #{$idPedido} fue cancelado.");
    }

    /** @return LengthAwarePaginator<int, Pedido> */
    private function listar(FiltroGestionRequest $request): LengthAwarePaginator
    {
        $usuario = $request->user();
        $estado = $request->estado();

        $pedidos = match (true) {
            $usuario->rol !== RolUsuario::Administrador => $this->pedidos->listarGestionDeSede($usuario->id_sede, $estado),
            $request->idSede() !== null => $this->pedidos->listarGestionDeSede($request->idSede(), $estado),
            default => $this->pedidos->listarGestionGlobal($estado),
        };

        // La tabla se actualiza desde otra URL, pero sus enlaces deben abrir la página completa.
        return $pedidos->withPath(route('gestion.pedidos.index'))->withQueryString();
    }
}
