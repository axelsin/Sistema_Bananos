<?php

namespace Tests\Support;

use App\Models\Usuario;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/** Busca un usuario en memoria con las mismas condiciones del login y sin base de datos. */
class ProveedorEnMemoria extends EloquentUserProvider
{
    public function __construct(private readonly Usuario $usuario)
    {
        parent::__construct(app('hash'), Usuario::class);
    }

    public function retrieveById($identifier): ?Usuario
    {
        return (int) $identifier === $this->usuario->id_usuario ? $this->usuario : null;
    }

    public function retrieveByCredentials(array $credentials): ?Usuario
    {
        unset($credentials['password']);

        foreach ($credentials as $columna => $valor) {
            if ($this->usuario->getAttribute($columna) !== $valor) {
                return null;
            }
        }

        return $this->usuario;
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        // No se guarda nada.
    }
}
