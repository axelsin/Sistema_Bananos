<?php

namespace App\Http\Controllers\Auth;

use App\DAO\Contracts\UsuarioDAO;
use App\Exceptions\Acceso\CorreoEnUsoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\RegistroRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Registro público: solo crea clientes. */
class RegistroController extends Controller
{
    public function create(): View
    {
        return view('auth.registro');
    }

    public function store(RegistroRequest $request, UsuarioDAO $usuarios): RedirectResponse
    {
        try {
            $usuario = $usuarios->registrarCliente($request->datosUsuario(), $request->datosDireccion());
        } catch (CorreoEnUsoException $error) {
            throw ValidationException::withMessages(['correo' => $error->getMessage()]);
        }

        Auth::login($usuario);
        $request->session()->regenerate();

        return redirect()->route('inicio')->with('success', 'Tu cuenta está lista.');
    }
}
