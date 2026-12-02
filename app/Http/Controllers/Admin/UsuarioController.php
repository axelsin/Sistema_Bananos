<?php

namespace App\Http\Controllers\Admin;

use App\DAO\Contracts\SedeDAO;
use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Exceptions\Acceso\SedeNoDisponibleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\CambiarActivoRequest;
use App\Http\Requests\Acceso\FiltrarPersonalRequest;
use App\Http\Requests\Acceso\GuardarPersonalRequest;
use App\Models\Sede;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Cuentas del personal. Los clientes no aparecen aquí y ninguna cuenta se borra. */
class UsuarioController extends Controller
{
    public function __construct(
        private readonly UsuarioDAO $usuarios,
        private readonly SedeDAO $sedes,
    ) {}

    public function index(FiltrarPersonalRequest $request): View
    {
        $filtros = $request->validated();

        return view('admin.usuarios.index', [
            'usuarios' => $this->usuarios->listarPersonal($filtros)->appends($filtros),
            'filtros' => $filtros,
            'roles' => $this->rolesDePersonal(),
            'sedes' => $this->sedes->listar(),
            'idActual' => $request->user()->id_usuario,
        ]);
    }

    public function create(): View
    {
        return $this->formulario(null, false);
    }

    public function store(GuardarPersonalRequest $request): RedirectResponse
    {
        $this->conErroresDeFormulario(fn () => $this->usuarios->crearPersonal(
            $request->user()->id_usuario,
            $request->datosUsuario(),
            $request->rol(),
            $request->idSede(),
        ));

        return redirect()->route('admin.usuarios.index')->with('success', 'Cuenta creada.');
    }

    public function edit(Request $request, int $idUsuario): View
    {
        $usuario = $this->usuarios->buscarPersonal($idUsuario) ?? abort(404);

        return $this->formulario($usuario, $usuario->id_usuario === $request->user()->id_usuario);
    }

    public function update(GuardarPersonalRequest $request, int $idUsuario): RedirectResponse
    {
        $this->conErroresDeFormulario(fn () => $this->usuarios->actualizarPersonal(
            $request->user()->id_usuario,
            $idUsuario,
            $request->datosUsuario(),
            $request->rol(),
            $request->idSede(),
        ));

        return redirect()->route('admin.usuarios.index')->with('success', 'Cuenta actualizada.');
    }

    public function cambiarActivo(CambiarActivoRequest $request, int $idUsuario): RedirectResponse
    {
        $usuario = $this->usuarios->cambiarActivo($request->user()->id_usuario, $idUsuario, $request->activo());

        return back()->with('success', $usuario->activo ? 'Cuenta activada.' : 'Cuenta desactivada.');
    }

    private function formulario(?Usuario $usuario, bool $esPropia): View
    {
        return view('admin.usuarios.formulario', [
            'usuario' => $usuario,
            'esPropia' => $esPropia,
            'roles' => $this->rolesDePersonal(),
            // Una sede inactiva solo aparece si la cuenta ya la tiene.
            'sedes' => $this->sedes->listar()->filter(
                fn (Sede $sede) => $sede->activa || $sede->id_sede === $usuario?->id_sede,
            ),
        ]);
    }

    /** @return list<RolUsuario> */
    private function rolesDePersonal(): array
    {
        return array_values(array_filter(RolUsuario::cases(), fn (RolUsuario $rol) => $rol->esPersonal()));
    }

    /** Muestra estos errores junto a su campo y conserva lo que se escribió. */
    private function conErroresDeFormulario(Closure $operacion): void
    {
        try {
            $operacion();
        } catch (CorreoEnUsoException $error) {
            throw ValidationException::withMessages(['correo' => $error->getMessage()]);
        } catch (SedeNoDisponibleException $error) {
            throw ValidationException::withMessages(['id_sede' => $error->getMessage()]);
        }
    }
}
