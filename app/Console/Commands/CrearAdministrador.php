<?php

namespace App\Console\Commands;

use App\DAO\Contracts\UsuarioDAO;
use App\Enums\RolUsuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** La contraseña se pide oculta: nunca es un argumento ni tiene un valor por defecto. */
class CrearAdministrador extends Command
{
    protected $signature = 'bananos:crear-administrador {correo : Correo del administrador}';

    protected $description = 'Crea un administrador o cambia la contraseña de uno que ya existe';

    public function handle(UsuarioDAO $usuarios): int
    {
        $correo = (string) $this->argument('correo');

        if (! $this->esValido(['correo' => $correo], ['correo' => ['required', 'email', 'max:120']])) {
            return self::FAILURE;
        }

        $usuario = $usuarios->buscarPorCorreo($correo);

        if ($usuario !== null && $usuario->rol !== RolUsuario::Administrador) {
            $this->components->error('Ese correo pertenece a un usuario que no es administrador.');

            return self::FAILURE;
        }

        if ($usuario !== null && ! $this->confirm('Ese administrador ya existe. ¿Quieres cambiar su contraseña?')) {
            return self::SUCCESS;
        }

        $nombre = $usuario->nombre ?? (string) $this->ask('Nombre');
        $datos = [
            'nombre' => $nombre,
            'password' => (string) $this->secret('Contraseña'),
            'password_confirmation' => (string) $this->secret('Repite la contraseña'),
        ];

        $valido = $this->esValido($datos, [
            'nombre' => ['required', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), $this->limiteDeBcrypt(...)],
        ]);

        if (! $valido) {
            return self::FAILURE;
        }

        if ($usuario !== null) {
            $usuarios->actualizar($usuario->id_usuario, ['password_hash' => $datos['password']]);
            $this->components->info('Contraseña actualizada.');
        } else {
            $usuarios->crear(
                ['nombre' => $nombre, 'correo' => $correo, 'password_hash' => $datos['password']],
                RolUsuario::Administrador,
                null,
            );
            $this->components->info('Administrador creado.');
        }

        return self::SUCCESS;
    }

    /** bcrypt ignora todo lo que pasa de 72 bytes, y una tilde ocupa 2. */
    private function limiteDeBcrypt(string $campo, mixed $valor, \Closure $fallar): void
    {
        if (strlen((string) $valor) > 72) {
            $fallar('La contraseña es demasiado larga.');
        }
    }

    /**
     * @param  array<string, string>  $datos
     * @param  array<string, mixed>  $reglas
     */
    private function esValido(array $datos, array $reglas): bool
    {
        $errores = Validator::make($datos, $reglas)->errors()->all();

        foreach ($errores as $error) {
            $this->components->error($error);
        }

        return $errores === [];
    }
}
