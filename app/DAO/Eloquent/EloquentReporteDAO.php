<?php

namespace App\DAO\Eloquent;

use App\DAO\Contracts\ReporteDAO;
use App\DAO\DTO\ReporteRecaudacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class EloquentReporteDAO extends EloquentDAO implements ReporteDAO
{
    /**
     * Es una sola consulta para que todas las cifras salgan de los mismos datos.
     *
     * - movimientos: una fila por cada cobro o reembolso.
     * - lineas: reparte cada movimiento entre sus productos y el envío. Aquí no se usa
     *   pago.monto, porque se repetiría en cada línea.
     * - resumen: los cuatro desgloses. GROUPING() = 0 indica a cuál pertenece cada fila.
     *   No sirve mirar los NULL: un pedido sin sede o un pago sin billetera también los tiene.
     * - control: el total según los pagos, para compararlo con los desgloses.
     */
    private const RECAUDACION = <<<'SQL'
        WITH filtro AS (
            SELECT CAST(? AS timestamptz) AS inicio,
                   CAST(? AS timestamptz) AS fin,
                   CAST(? AS integer)     AS id_sede
        ),
        movimientos AS (
            SELECT pg.id_pedido, pg.metodo, pg.billetera, pg.monto,
                   FALSE AS es_reembolso, pg.fecha_verificacion AS fecha
              FROM bananos.pago pg
              CROSS JOIN filtro f
             WHERE pg.estado IN ('verificado', 'reembolsado')
               AND pg.fecha_verificacion >= f.inicio AND pg.fecha_verificacion < f.fin
            UNION ALL
            SELECT pg.id_pedido, pg.metodo, pg.billetera, pg.monto,
                   TRUE, pg.fecha_reembolso
              FROM bananos.pago pg
              CROSS JOIN filtro f
             WHERE pg.estado = 'reembolsado'
               AND pg.fecha_reembolso >= f.inicio AND pg.fecha_reembolso < f.fin
        ),
        base AS (
            SELECT m.id_pedido, m.metodo, m.billetera, m.monto, m.es_reembolso,
                   (m.fecha AT TIME ZONE 'America/Lima')::date AS dia,
                   p.id_sede, p.costo_envio
              FROM movimientos m
              JOIN bananos.pedido p ON p.id_pedido = m.id_pedido
              CROSS JOIN filtro f
             WHERE f.id_sede IS NULL OR p.id_sede = f.id_sede
        ),
        lineas AS (
            SELECT b.dia, b.id_sede, b.metodo, b.billetera, b.es_reembolso,
                   FALSE AS es_envio, d.id_producto, d.subtotal AS importe
              FROM base b
              JOIN bananos.detalle_pedido d ON d.id_pedido = b.id_pedido
            UNION ALL
            SELECT b.dia, b.id_sede, b.metodo, b.billetera, b.es_reembolso,
                   TRUE, NULL, b.costo_envio
              FROM base b
             WHERE b.costo_envio > 0
        ),
        resumen AS (
            SELECT CASE
                       WHEN GROUPING(dia) = 0     THEN 'dia'
                       WHEN GROUPING(id_sede) = 0 THEN 'sede'
                       WHEN GROUPING(metodo) = 0  THEN 'metodo'
                       WHEN es_envio              THEN 'envio'
                       ELSE 'producto'
                   END AS nivel,
                   dia, id_sede, id_producto, metodo, billetera,
                   COALESCE(SUM(importe) FILTER (WHERE NOT es_reembolso), 0.00) AS cobrado,
                   COALESCE(SUM(importe) FILTER (WHERE es_reembolso), 0.00)     AS reembolsado
              FROM lineas
             GROUP BY GROUPING SETS ((dia), (id_sede), (es_envio, id_producto), (metodo, billetera))
        )
        SELECT r.nivel, to_char(r.dia, 'YYYY-MM-DD') AS dia,
               r.metodo::text AS metodo, r.billetera::text AS billetera,
               COALESCE(s.nombre, pr.nombre)::text AS nombre, r.cobrado, r.reembolsado
          FROM resumen r
          LEFT JOIN bananos.sede s      ON s.id_sede = r.id_sede
          LEFT JOIN bananos.producto pr ON pr.id_producto = r.id_producto
        UNION ALL
        -- Sedes sin movimientos: las activas o, si hay filtro, solo la elegida
        SELECT 'sede', NULL, NULL, NULL, s.nombre::text, 0.00, 0.00
          FROM bananos.sede s
          CROSS JOIN filtro f
         WHERE (s.id_sede = f.id_sede OR (f.id_sede IS NULL AND s.activa))
           AND NOT EXISTS (SELECT 1 FROM resumen r WHERE r.nivel = 'sede' AND r.id_sede = s.id_sede)
        UNION ALL
        SELECT 'control', NULL, NULL, NULL, NULL,
               COALESCE(SUM(monto) FILTER (WHERE NOT es_reembolso), 0.00),
               COALESCE(SUM(monto) FILTER (WHERE es_reembolso), 0.00)
          FROM base
         ORDER BY nombre NULLS LAST
        SQL;

    public function recaudacion(CarbonImmutable $desde, CarbonImmutable $hasta, ?int $idSede): ReporteRecaudacion
    {
        $desde = $desde->setTimezone('America/Lima')->startOfDay();
        $hasta = $hasta->setTimezone('America/Lima')->startOfDay();

        // Va desde el primer día hasta antes del día siguiente al último.
        $filas = DB::select(self::RECAUDACION, [
            $desde->format('Y-m-d H:i:sP'),
            $hasta->addDay()->format('Y-m-d H:i:sP'),
            $idSede,
        ]);

        return ReporteRecaudacion::desdeFilas($desde, $hasta, $idSede, $filas);
    }
}
