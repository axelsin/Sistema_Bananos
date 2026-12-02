<?php

namespace App\Http\Controllers\Cliente;

use App\DAO\Contracts\CarritoDAO;
use App\DAO\Contracts\SedeDAO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\ElegirSedeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** RF-02: selector de sedes. */
class SedeController extends Controller
{
    public function __construct(
        private readonly CarritoDAO $carritos,
        private readonly SedeDAO $sedes,
    ) {}

    public function index(Request $request): View
    {
        return view('cliente.sedes.index', [
            'sedes' => $this->sedes->listar(soloActivas: true),
            'idSedeActual' => $this->carritos->buscarActivoConSede($request->user()->id_usuario)?->id_sede,
        ]);
    }

    public function update(ElegirSedeRequest $request): RedirectResponse
    {
        $this->carritos->elegirSede($request->user()->id_usuario, (int) $request->validated('id_sede'));

        return to_route('cliente.menu.index')
            ->with('success', 'Sede elegida. Tu carrito se conserva: revisa si todo está disponible aquí.');
    }
}
