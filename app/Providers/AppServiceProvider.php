<?php

namespace App\Providers;

use App\Database\ConectorPostgres;
use App\Support\BaseDePruebas;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind('db.connector.pgsql', ConectorPostgres::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Bloquea migrate:fresh, refresh, reset, rollback y db:wipe fuera de la base de pruebas.
        DB::prohibitDestructiveCommands(! BaseDePruebas::esSegura());

        // Fuera de producción, avisa de consultas N+1 y de atributos que no existen.
        Model::shouldBeStrict(! $this->app->isProduction());

        Paginator::defaultView('layouts.paginacion');

        $this->limitarIntentos();
    }

    private function limitarIntentos(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            // El límite se aplica antes de validar: el correo puede llegar como lista.
            $correo = $request->input('correo');
            $correo = is_string($correo) ? Str::lower(trim($correo)) : '';

            return [
                Limit::perMinute(5)->by("correo:{$correo}|{$request->ip()}")->response($this->avisoDeLimite('login')),
                Limit::perMinute(20)->by("ip:{$request->ip()}")->response($this->avisoDeLimite('login')),
            ];
        });

        RateLimiter::for('registro', fn (Request $request): Limit => Limit::perMinute(10)
            ->by("ip:{$request->ip()}")
            ->response($this->avisoDeLimite('registro')));

        // Rutas públicas de la carta (routes/publico.php), con un límite por IP para cada una.
        RateLimiter::for('disponibilidad', fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('imagenes', fn (Request $request): Limit => Limit::perMinute(300)->by((string) $request->ip()));
    }

    /** Muestra el límite como un error del formulario, sin guardar las contraseñas. */
    private function avisoDeLimite(string $ruta): Closure
    {
        return function (Request $request, array $cabeceras) use ($ruta) {
            $mensaje = __('auth.throttle', ['seconds' => $cabeceras['Retry-After'] ?? 60]);

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 429, $cabeceras)
                : redirect()->route($ruta)
                    ->withInput($request->except(['password', 'password_confirmation']))
                    ->withErrors(['correo' => $mensaje]);
        };
    }
}