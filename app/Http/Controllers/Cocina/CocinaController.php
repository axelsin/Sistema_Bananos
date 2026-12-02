<?php

namespace App\Http\Controllers\Cocina;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Enums\RolUsuario;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operaciones\TableroCocinaRequest;
use Illuminate\Contracts\View\View;

/** K01: pedidos pagados de una sede. */
class CocinaController extends Controller
{
    public function __construct(
        private readonly PedidoDAO $pedidos,
        private readonly SedeDAO $sedes,
    ) {}

    public function index(TableroCocinaRequest $request): View
    {
        $idSede = $request->idSede();
        $sede = $idSede === null ? null : $this->sedes->buscar($idSede);
        abort_if($idSede !== null && $sede === null, 404);

        return view('cocina.index', [
            'sede' => $sede,
            'sedes' => $request->user()->rol === RolUsuario::Administrador ? $this->sedes->listar() : null,
            'pedidos' => $sede === null ? null : $this->pedidos->listarParaCocina($sede->id_sede),
        ]);
    }

    /** Parte de la pantalla que se actualiza sola. */
    public function tablero(TableroCocinaRequest $request): View
    {
        return view('cocina._tablero', [
            'pedidos' => $this->pedidos->listarParaCocina($request->idSede()),
        ]);
    }
}
