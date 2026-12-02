<?php

namespace App\Support;

use Illuminate\Database\Connection;

/**
 * Compara el esquema "bananos" de la base con el script del equipo.
 * Así la migración puede usar un esquema ya creado sin volver a ejecutar el script.
 *
 * @phpstan-type Objetos array{
 *     tablas: array<string, list<string>>, enums: array<string, list<string>>,
 *     vistas: list<string>, funciones: list<string>, triggers: list<string>}
 */
final class EsquemaBase
{
    public static function sql(): string
    {
        return file_get_contents(database_path('sql/bananos_base.sql'));
    }

    /** @return Objetos Objetos que crea el script. */
    public static function esperado(): array
    {
        $sql = self::sql();

        // Las columnas empiezan con 4 espacios y minúscula; las restricciones, con mayúscula.
        preg_match_all('/^CREATE TABLE (\w+) \((.*?)^\);/ms', $sql, $bloques, PREG_SET_ORDER);
        $tablas = [];
        foreach ($bloques as [, $tabla, $cuerpo]) {
            preg_match_all('/^ {4}([a-z_]+)\s+[A-Za-z]/m', $cuerpo, $columnas);
            $tablas[$tabla] = $columnas[1];
        }

        preg_match_all('/^CREATE TYPE (\w+)\s+AS ENUM \((.*?)\);/m', $sql, $tipos, PREG_SET_ORDER);
        $enums = [];
        foreach ($tipos as [, $tipo, $lista]) {
            preg_match_all("/'([^']+)'/", $lista, $valores);
            $enums[$tipo] = $valores[1];
        }

        return [
            'tablas' => $tablas,
            'enums' => $enums,
            'vistas' => self::nombres('/^CREATE VIEW (\w+)/m', $sql),
            'funciones' => self::nombres('/^CREATE OR REPLACE FUNCTION (\w+)/m', $sql),
            'triggers' => self::nombres('/^CREATE (?:CONSTRAINT )?TRIGGER (\w+)/m', $sql),
        ];
    }

    /**
     * La migración base revisa bananos. Después de la 000700, el sistema está en public.
     *
     * @return Objetos Objetos que ya existen en el esquema.
     */
    public static function actual(Connection $db, string $esquema = 'bananos'): array
    {
        $tablas = [];
        foreach ($db->select(<<<'SQL'
            SELECT c.relname AS tabla, a.attname AS columna
              FROM pg_catalog.pg_class c
              JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
              JOIN pg_catalog.pg_attribute a ON a.attrelid = c.oid
             WHERE n.nspname = ? AND c.relkind IN ('r', 'p')
               AND a.attnum > 0 AND NOT a.attisdropped
             ORDER BY c.relname, a.attnum
            SQL, [$esquema]) as $fila) {
            $tablas[$fila->tabla][] = $fila->columna;
        }

        $enums = [];
        foreach ($db->select(<<<'SQL'
            SELECT t.typname AS tipo, e.enumlabel AS valor
              FROM pg_catalog.pg_enum e
              JOIN pg_catalog.pg_type t ON t.oid = e.enumtypid
              JOIN pg_catalog.pg_namespace n ON n.oid = t.typnamespace
             WHERE n.nspname = ?
             ORDER BY t.typname, e.enumsortorder
            SQL, [$esquema]) as $fila) {
            $enums[$fila->tipo][] = $fila->valor;
        }

        $lista = fn (string $sql): array => array_column($db->select($sql, [$esquema]), 'nombre');

        return [
            'tablas' => $tablas,
            'enums' => $enums,
            'vistas' => $lista('SELECT viewname AS nombre FROM pg_catalog.pg_views WHERE schemaname = ?'),
            'funciones' => $lista(<<<'SQL'
                SELECT p.proname AS nombre FROM pg_catalog.pg_proc p
                  JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
                 WHERE n.nspname = ?
                SQL),
            'triggers' => $lista(<<<'SQL'
                SELECT t.tgname AS nombre FROM pg_catalog.pg_trigger t
                  JOIN pg_catalog.pg_class c ON c.oid = t.tgrelid
                  JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                 WHERE n.nspname = ? AND NOT t.tgisinternal
                SQL),
        ];
    }

    /**
     * Indica si falta todo lo del script. No cuenta las funciones: migrate:fresh no las
     * borra y el script las vuelve a crear con CREATE OR REPLACE.
     *
     * @param  Objetos  $actual
     */
    public static function sinInstalar(array $actual): bool
    {
        $esperado = self::esperado();

        return array_intersect_key($esperado['tablas'], $actual['tablas']) === []
            && array_intersect_key($esperado['enums'], $actual['enums']) === []
            && array_intersect($esperado['vistas'], $actual['vistas']) === [];
    }

    /**
     * Compara nombres, columnas y valores de enums. No compara tipos de columna ni el
     * código de las funciones.
     *
     * @param  Objetos  $actual
     * @return list<string>
     */
    public static function diferencias(array $actual): array
    {
        $esperado = self::esperado();
        $diferencias = [];

        foreach ($esperado['tablas'] as $tabla => $columnas) {
            if (! isset($actual['tablas'][$tabla])) {
                $diferencias[] = "falta la tabla {$tabla}";

                continue;
            }
            foreach (array_diff($columnas, $actual['tablas'][$tabla]) as $columna) {
                $diferencias[] = "falta la columna {$tabla}.{$columna}";
            }
            foreach (array_diff($actual['tablas'][$tabla], $columnas) as $columna) {
                $diferencias[] = "sobra la columna {$tabla}.{$columna}";
            }
        }

        foreach ($esperado['enums'] as $tipo => $valores) {
            if (($actual['enums'][$tipo] ?? null) !== $valores) {
                $diferencias[] = "el tipo {$tipo} falta o tiene otros valores";
            }
        }

        foreach (['vistas' => 'vista', 'funciones' => 'función', 'triggers' => 'trigger'] as $clave => $nombre) {
            foreach (array_diff($esperado[$clave], $actual[$clave]) as $objeto) {
                $diferencias[] = "falta ({$nombre}): {$objeto}";
            }
        }

        return $diferencias;
    }

    /** @return list<string> */
    private static function nombres(string $patron, string $sql): array
    {
        preg_match_all($patron, $sql, $coincidencias);

        return $coincidencias[1];
    }
}
