<?php

namespace App\Http\Controllers\Gestion;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operaciones\FiltroHistorialRequest;
use Illuminate\Contracts\View\View;

/** A01: historial de todas las sedes. Solo para el administrador. */
class HistorialController extends Controller
{
    public function __construct(
        private readonly PedidoDAO $pedidos,
        private readonly SedeDAO $sedes,
    ) {}

    public function index(FiltroHistorialRequest $request): View
    {
        $idSede = $request->idSede();
        $pedidos = $idSede === null
            ? $this->pedidos->historialGlobal($request->rango())
            : $this->pedidos->historialDeSede($idSede, $request->rango());

        return view('gestion.pedidos.historial', [
            'pedidos' => $pedidos->withQueryString(),
            'sedes' => $this->sedes->listar(),
            'filtros' => $request->validated(),
        ]);
    }
}
