<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Acceso\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        // El mismo mensaje en todos los casos: no revela si el correo existe o está inactivo.
        if (! Auth::attempt($request->validated() + ['activo' => true])) {
            throw ValidationException::withMessages(['correo' => __('auth.failed')]);
        }

        $request->session()->regenerate();

        // Sin intended(): la página anterior puede ser de otro rol.
        return redirect()->route('inicio');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
