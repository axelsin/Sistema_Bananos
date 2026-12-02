-- =====================================================================
--  Funciones, triggers y vista que aplican las reglas de los RF.
--
--  Todas las funciones fijan su search_path para funcionar igual desde
--  Laravel y desde el editor SQL de Supabase. CREATE OR REPLACE FUNCTION
--  borra ese ajuste si no se repite.
--
--  Los triggers BEFORE se ejecutan por orden alfabético. En pedido:
--    INSERT: roles, sede, total
--    UPDATE: estado, roles, sede, total, upd
-- =====================================================================

-- Funciones del script que no cambian
ALTER FUNCTION bananos.fn_set_fecha_actualizacion() SET search_path = bananos, pg_temp;
ALTER FUNCTION bananos.fn_pedido_calcular_total()   SET search_path = bananos, pg_temp;
ALTER FUNCTION bananos.fn_recalcular_pedido()       SET search_path = bananos, pg_temp;

-- ---------------------------------------------------------------------
-- PEDIDO
-- ---------------------------------------------------------------------

-- Un pedido nuevo empieza pendiente de pago, en una sede activa que ya no cambia.
-- Un pedido anterior sin sede puede recibirla una sola vez.
CREATE OR REPLACE FUNCTION bananos.fn_pedido_validar_sede() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.estado <> 'pendiente_pago' THEN
            RAISE EXCEPTION 'Un pedido nuevo debe empezar pendiente de pago';
        END IF;
        IF NEW.id_sede IS NULL OR NOT EXISTS
           (SELECT 1 FROM sede WHERE id_sede = NEW.id_sede AND activa) THEN
            RAISE EXCEPTION 'El pedido necesita una sede activa';
        END IF;
    ELSIF OLD.id_sede IS NOT NULL AND NEW.id_sede IS DISTINCT FROM OLD.id_sede THEN
        RAISE EXCEPTION 'No se puede cambiar la sede de un pedido';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER trg_pedido_sede BEFORE INSERT OR UPDATE ON bananos.pedido
    FOR EACH ROW EXECUTE FUNCTION bananos.fn_pedido_validar_sede();

-- Valida el cambio de estado y registra el historial y la notificación.
-- La aplicación indica quién hace el cambio en bananos.id_usuario (ver EloquentDAO).
CREATE OR REPLACE FUNCTION bananos.fn_pedido_cambio_estado() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
DECLARE
    v_ok      BOOLEAN;
    v_actor   INT := NULLIF(current_setting('bananos.id_usuario', true), '')::INT;
    v_mensaje TEXT;
BEGIN
    IF NEW.estado IS DISTINCT FROM OLD.estado THEN
        v_ok := CASE OLD.estado
            WHEN 'pendiente_pago' THEN NEW.estado IN ('recibido', 'cancelado')
            WHEN 'recibido'       THEN NEW.estado IN ('preparacion', 'cancelado')
            WHEN 'preparacion'    THEN NEW.estado IN ('listo', 'cancelado')
            WHEN 'listo'          THEN
                (NEW.tipo_entrega =  'domicilio' AND NEW.estado = 'en_camino') OR
                (NEW.tipo_entrega <> 'domicilio' AND NEW.estado = 'entregado')
            WHEN 'en_camino'      THEN NEW.estado = 'entregado'
            ELSE FALSE      -- entregado y cancelado son estados finales
        END;
        IF NOT v_ok THEN
            RAISE EXCEPTION 'Transición de estado no permitida: % -> %', OLD.estado, NEW.estado;
        END IF;

        -- Nada llega a cocina sin pago verificado, tampoco en efectivo
        IF NEW.estado IN ('recibido', 'preparacion') AND NOT EXISTS
           (SELECT 1 FROM pago WHERE id_pedido = NEW.id_pedido AND estado = 'verificado') THEN
            RAISE EXCEPTION 'El pago del pedido % aún no está verificado', NEW.id_pedido;
        END IF;

        -- Para cancelar un pedido pagado, primero se registra el reembolso
        IF NEW.estado = 'cancelado' AND EXISTS
           (SELECT 1 FROM pago WHERE id_pedido = NEW.id_pedido AND estado = 'verificado') THEN
            RAISE EXCEPTION 'El pedido % está pagado: registra el reembolso antes de cancelarlo', NEW.id_pedido;
        END IF;

        -- clock_timestamp() es la hora real; now() es la hora en que empezó la transacción
        IF NEW.estado = 'recibido'  THEN NEW.fecha_recibido := clock_timestamp(); END IF;
        IF NEW.estado = 'listo'     THEN NEW.fecha_listo    := now(); END IF;
        IF NEW.estado = 'entregado' THEN NEW.fecha_entrega  := now(); END IF;

        INSERT INTO historial_estado_pedido(id_pedido, estado_anterior, estado_nuevo, id_usuario)
        VALUES (NEW.id_pedido, OLD.estado, NEW.estado, v_actor);

        v_mensaje := 'Tu pedido #' || NEW.id_pedido || CASE
            WHEN NEW.estado = 'recibido'    THEN ' fue recibido'
            WHEN NEW.estado = 'preparacion' THEN ' está en preparación'
            WHEN NEW.estado = 'listo' AND NEW.tipo_entrega = 'domicilio'
                                            THEN ' está listo y pronto saldrá a reparto'
            WHEN NEW.estado = 'listo'       THEN ' está listo para recoger'
            WHEN NEW.estado = 'en_camino'   THEN ' está en camino'
            WHEN NEW.estado = 'entregado'   THEN ' fue entregado'
            ELSE ' fue cancelado'
        END;
        INSERT INTO notificacion(id_usuario, id_pedido, canal, mensaje, estado)
        VALUES (NEW.id_usuario, NEW.id_pedido, 'sistema', v_mensaje, NEW.estado);
    END IF;
    RETURN NEW;
END;
$$;

CREATE OR REPLACE FUNCTION bananos.fn_pedido_historial_inicial() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
BEGIN
    INSERT INTO historial_estado_pedido(id_pedido, estado_anterior, estado_nuevo, id_usuario)
    VALUES (NEW.id_pedido, NULL, NEW.estado,
            COALESCE(NULLIF(current_setting('bananos.id_usuario', true), '')::INT, NEW.id_usuario));
    RETURN NEW;
END;
$$;

-- Solo valida al asignar a alguien: si el trabajador cambia de rol,
-- sus pedidos anteriores no se quedan bloqueados.
CREATE OR REPLACE FUNCTION bananos.fn_pedido_validar_roles() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
BEGIN
    IF NEW.id_cocinero IS NOT NULL
       AND (TG_OP = 'INSERT' OR NEW.id_cocinero IS DISTINCT FROM OLD.id_cocinero)
       AND NOT EXISTS (SELECT 1 FROM usuario
                        WHERE id_usuario = NEW.id_cocinero AND rol IN ('cocina', 'administrador')) THEN
        RAISE EXCEPTION 'El usuario % no tiene rol de cocina', NEW.id_cocinero;
    END IF;
    IF NEW.id_repartidor IS NOT NULL
       AND (TG_OP = 'INSERT' OR NEW.id_repartidor IS DISTINCT FROM OLD.id_repartidor)
       AND NOT EXISTS (SELECT 1 FROM usuario
                        WHERE id_usuario = NEW.id_repartidor AND rol IN ('repartidor', 'administrador')) THEN
        RAISE EXCEPTION 'El usuario % no tiene rol de repartidor', NEW.id_repartidor;
    END IF;
    RETURN NEW;
END;
$$;

-- ---------------------------------------------------------------------
-- DETALLE DEL PEDIDO Y ADICIONES
-- ---------------------------------------------------------------------

-- Guarda el nombre y el precio al comprar. Después solo recalcula los montos,
-- aunque el producto ya no esté disponible.
CREATE OR REPLACE FUNCTION bananos.fn_detalle_before() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
DECLARE
    v_nombre VARCHAR(80);
    v_precio NUMERIC(10,2);
    v_disp   BOOLEAN;
BEGIN
    IF TG_OP = 'INSERT' OR NEW.id_producto IS DISTINCT FROM OLD.id_producto THEN
        SELECT nombre, precio, disponible INTO v_nombre, v_precio, v_disp
          FROM producto WHERE id_producto = NEW.id_producto;
        IF NOT FOUND OR NOT v_disp THEN
            RAISE EXCEPTION 'El producto % no está disponible', NEW.id_producto;
        END IF;
        NEW.nombre_producto := v_nombre;
        NEW.precio_unitario := v_precio;
    END IF;
    NEW.precio_adiciones := COALESCE(
        (SELECT SUM(da.precio_unitario) FROM detalle_pedido_adicion da
          WHERE da.id_detalle = NEW.id_detalle), 0);
    NEW.subtotal := NEW.cantidad * (NEW.precio_unitario + NEW.precio_adiciones);
    RETURN NEW;
END;
$$;

-- El nombre y el precio de la adición se leen de la base, nunca del navegador
CREATE OR REPLACE FUNCTION bananos.fn_detalle_adicion_before() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
DECLARE
    v_nombre VARCHAR(60);
    v_precio NUMERIC(10,2);
    v_activa BOOLEAN;
BEGIN
    SELECT nombre, precio, activa INTO v_nombre, v_precio, v_activa
      FROM adicion WHERE id_adicion = NEW.id_adicion;
    IF NOT FOUND OR NOT v_activa THEN
        RAISE EXCEPTION 'La adición % no está disponible', NEW.id_adicion;
    END IF;
    NEW.nombre          := v_nombre;
    NEW.precio_unitario := v_precio;
    RETURN NEW;
END;
$$;
CREATE TRIGGER trg_detalle_adicion_before BEFORE INSERT ON bananos.detalle_pedido_adicion
    FOR EACH ROW EXECUTE FUNCTION bananos.fn_detalle_adicion_before();

-- Este UPDATE no cambia datos: activa trg_detalle_before, que recalcula los montos de la línea
CREATE OR REPLACE FUNCTION bananos.fn_detalle_adicion_recalcular() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
BEGIN
    UPDATE detalle_pedido SET precio_adiciones = precio_adiciones
     WHERE id_detalle = COALESCE(NEW.id_detalle, OLD.id_detalle);
    RETURN NULL;
END;
$$;
CREATE TRIGGER trg_detalle_adicion_recalcular
    AFTER INSERT OR DELETE ON bananos.detalle_pedido_adicion
    FOR EACH ROW EXECUTE FUNCTION bananos.fn_detalle_adicion_recalcular();

-- ---------------------------------------------------------------------
-- PAGO
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION bananos.fn_pago_validar_monto() RETURNS trigger
LANGUAGE plpgsql SET search_path = bananos, pg_temp AS $$
DECLARE
    v_total NUMERIC(10,2);
BEGIN
    SELECT total INTO v_total FROM pedido WHERE id_pedido = NEW.id_pedido;
    IF NEW.monto <> v_total THEN
        RAISE EXCEPTION 'El monto % no coincide con el total del pedido (%)', NEW.monto, v_total;
    END IF;

    -- Los pagos anteriores sin billetera se pueden actualizar; los nuevos deben indicarla
    IF NEW.metodo = 'billetera_digital' AND NEW.billetera IS NULL
       AND (TG_OP = 'INSERT' OR OLD.metodo <> NEW.metodo OR OLD.billetera IS NOT NULL) THEN
        RAISE EXCEPTION 'Indica si el pago es con Yape o con Plin';
    END IF;

    IF NEW.estado = 'pendiente' THEN        -- pago nuevo o corregido
        NEW.fecha_verificacion := NULL;
        NEW.id_verificador     := NULL;
    ELSIF NEW.estado IN ('verificado', 'rechazado') AND NEW.fecha_verificacion IS NULL THEN
        NEW.fecha_verificacion := now();
    ELSIF NEW.estado = 'reembolsado' AND NEW.fecha_reembolso IS NULL
          AND (TG_OP = 'INSERT' OR OLD.estado <> 'reembolsado') THEN
        NEW.fecha_reembolso := now();
    END IF;
    RETURN NEW;
END;
$$;

-- ---------------------------------------------------------------------
-- VISTAS
-- ---------------------------------------------------------------------

-- Solo pedidos con pago verificado, por orden de confirmación del pago.
-- CREATE OR REPLACE VIEW exige dejar las columnas nuevas al final.
CREATE OR REPLACE VIEW bananos.v_panel_cocina AS
SELECT p.id_pedido, p.fecha_hora, p.estado, p.tipo_entrega, p.observaciones,
       u.nombre AS cliente,
       string_agg(d.cantidad || ' x ' || COALESCE(d.nombre_producto, pr.nombre)
                  || COALESCE(' | azúcar: ' || d.nivel_azucar::text, '')
                  || COALESCE(' | leche: '  || d.tipo_leche::text, '')
                  || COALESCE(' | + ' || ad.nombres, '')
                  || COALESCE(' (' || d.observacion || ')', ''),
                  E'\n' ORDER BY pr.nombre, d.id_detalle) AS items,
       p.id_sede,
       COALESCE(p.fecha_recibido, p.fecha_hora) AS fecha_cola
FROM bananos.pedido p
JOIN bananos.usuario u         ON u.id_usuario = p.id_usuario
JOIN bananos.detalle_pedido d  ON d.id_pedido = p.id_pedido
JOIN bananos.producto pr       ON pr.id_producto = d.id_producto
JOIN bananos.pago pg           ON pg.id_pedido = p.id_pedido AND pg.estado = 'verificado'
LEFT JOIN LATERAL (
    SELECT string_agg(da.nombre, ', ' ORDER BY da.nombre) AS nombres
      FROM bananos.detalle_pedido_adicion da
     WHERE da.id_detalle = d.id_detalle
) ad ON TRUE
WHERE p.estado IN ('recibido', 'preparacion')
GROUP BY p.id_pedido, u.nombre
ORDER BY COALESCE(p.fecha_recibido, p.fecha_hora), p.id_pedido;

-- Las vistas de ventas del script siguen igual, pero RF-13 no las usa:
-- cuentan pedidos entregados y no separan por sede.
COMMENT ON VIEW bananos.v_ventas_diarias IS
    'Pedidos entregados. El reporte de recaudación (RF-13) usa ReporteDAO.';
COMMENT ON VIEW bananos.v_productos_mas_vendidos IS
    'Pedidos entregados. El reporte de recaudación (RF-13) usa ReporteDAO.';
COMMENT ON VIEW bananos.v_ventas_por_metodo IS
    'Pedidos entregados. El reporte de recaudación (RF-13) usa ReporteDAO.';
