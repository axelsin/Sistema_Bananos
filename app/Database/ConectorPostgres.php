<?php

namespace App\Database;

use Illuminate\Database\Connectors\PostgresConnector;

/**
 * Laravel configura la zona horaria y el search_path en dos viajes a la base, en cada
 * solicitud que la usa. Este conector los envía juntos, en un solo viaje.
 */
class ConectorPostgres extends PostgresConnector
{
    protected function configureTimezone($connection, array $config)
    {
        // Se configura junto con el search_path.
    }

    protected function configureSearchPath($connection, $config)
    {
        $ordenes = [];

        if (isset($config['timezone'])) {
            $ordenes[] = "set time zone '{$config['timezone']}'";
        }
        if (isset($config['search_path'])) {
            $ordenes[] = 'set search_path to '.$this->quoteSearchPath($this->parseSearchPath($config['search_path']));
        }

        if ($ordenes !== []) {
            $connection->exec(implode('; ', $ordenes));
        }
    }
}
