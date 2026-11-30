<?php

namespace App\Http\Controllers;

use App\Enums\RolUsuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** Lleva a cada usuario a la pantalla principal de su rol. */
class InicioController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $usuario = $request->user();

        if ($usuario === null) {
            $request->session()->reflash();

            return redirect()->route('login');
        }

        $ruta = match ($usuario->rol) {
            RolUsuario::Cliente => 'cliente.menu.index',
            RolUsuario::Caja => 'caja.pagos.index',
            RolUsuario::Cocina => 'cocina.index',
            RolUsuario::Repartidor => 'reparto.index',
            RolUsuario::Administrador => 'gestion.pedidos.index',
        };

        $sinSede = $usuario->rol->requiereSede() && $usuario->id_sede === null;

        if (! $sinSede && Route::has($ruta)) {
            // Conserva los avisos: se muestran en la siguiente pantalla.
            $request->session()->reflash();

            return redirect()->route($ruta);
        }

        // Esta página no redirige, así que no puede formar un bucle.
        return view('auth.inicio', [
            'layout' => $usuario->rol->esPersonal() ? 'layouts.personal' : 'layouts.cliente',
            'sinSede' => $sinSede,
        ]);
    }
}
