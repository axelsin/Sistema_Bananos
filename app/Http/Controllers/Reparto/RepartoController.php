<?php

namespace App\Http\Controllers\Reparto;

use App\DAO\Contracts\PedidoDAO;
use App\DAO\DTO\RangoFechas;
use App\Enums\EstadoPedido;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Pedidos a domicilio que el repartidor puede tomar y los que ya tomó. */
class RepartoController extends Controller
{
    public function __construct(private readonly PedidoDAO $pedidos) {}

    public function index(Request $request): View
    {
        return view('reparto.index', $this->datos($request->user()));
    }

    /** Parte de la pantalla que se actualiza sola. */
    public function lista(Request $request): View
    {
        return view('reparto._lista', $this->datos($request->user()));
    }

    /** @return array<string, mixed> */
    private function datos(Usuario $repartidor): array
    {
        $propios = $this->pedidos
            ->listarDeRepartidor($repartidor->id_usuario, $repartidor->id_sede, RangoFechas::hoy());

        return [
            'porRepartir' => $this->pedidos->listarPorRepartir($repartidor->id_sede),
            'enCamino' => $propios->where('estado', EstadoPedido::EnCamino),
            'entregados' => $propios->where('estado', EstadoPedido::Entregado),
        ];
    }
}
