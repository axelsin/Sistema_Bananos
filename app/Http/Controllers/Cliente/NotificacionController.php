<?php

namespace App\Http\Controllers\Cliente;

use App\DAO\Contracts\NotificacionDAO;
use App\Http\Controllers\Controller;
use App\Models\Notificacion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** C10: notificaciones del cliente. Las de otra persona responden 404. */
class NotificacionController extends Controller
{
    public function __construct(private readonly NotificacionDAO $notificaciones) {}

    public function index(Request $request): View
    {
        return view('cliente.notificaciones.index', [
            'notificaciones' => $this->notificaciones->listarPorUsuario($request->user()->id_usuario),
        ]);
    }

    /** Lo consulta la cabecera (public/js/avisos-cliente.js). */
    public function nuevas(Request $request): JsonResponse
    {
        $idUsuario = $request->user()->id_usuario;

        return response()->json([
            'no_leidas' => $this->notificaciones->contarNoLeidas($idUsuario),
            'items' => $this->notificaciones->listarNoLeidas($idUsuario)
                ->map(fn (Notificacion $notificacion) => [
                    'id' => $notificacion->id_notificacion,
                    'mensaje' => $notificacion->mensaje,
                    'estado' => $notificacion->estado?->value,
                    'id_pedido' => $notificacion->id_pedido,
                ])
                ->values(),
        ]);
    }

    public function leida(Request $request, int $idNotificacion): RedirectResponse|JsonResponse
    {
        abort_unless($this->notificaciones->marcarLeida($idNotificacion, $request->user()->id_usuario), 404);
        $mensaje = 'La notificación se marcó como leída.';

        return $request->expectsJson()
            ? response()->json(['message' => $mensaje])
            : back()->with('success', $mensaje);
    }
}
