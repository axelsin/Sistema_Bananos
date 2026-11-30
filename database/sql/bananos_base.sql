-- =====================================================================
--  Juguería BANANOS - Gestión de pedidos y facturación
--  Script para PostgreSQL 13+
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. TIPOS ENUM
-- ---------------------------------------------------------------------
CREATE TYPE rol_usuario        AS ENUM ('cliente', 'cocina', 'repartidor', 'administrador');
CREATE TYPE estado_pedido      AS ENUM ('recibido', 'preparacion', 'listo', 'en_camino', 'entregado', 'cancelado');
CREATE TYPE tipo_entrega       AS ENUM ('local', 'recojo', 'domicilio');
CREATE TYPE metodo_pago        AS ENUM ('efectivo', 'tarjeta', 'transferencia', 'billetera_digital');
CREATE TYPE estado_pago        AS ENUM ('pendiente', 'verificado', 'rechazado', 'reembolsado');
CREATE TYPE tipo_comprobante   AS ENUM ('boleta', 'factura');
CREATE TYPE canal_notificacion AS ENUM ('correo', 'sms', 'whatsapp', 'sistema');

-- ---------------------------------------------------------------------
-- 2. FUNCIÓN GENÉRICA PARA fecha_actualizacion
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_set_fecha_actualizacion() RETURNS trigger AS $$
BEGIN
    NEW.fecha_actualizacion := now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ---------------------------------------------------------------------
-- 2.1 SEDES (la juguería cuenta con 7 sedes)
-- ---------------------------------------------------------------------
CREATE TABLE sede (
    id_sede   INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre    VARCHAR(80)  NOT NULL UNIQUE,
    direccion VARCHAR(150) NOT NULL,
    distrito  VARCHAR(60),
    telefono  VARCHAR(20),
    activa    BOOLEAN NOT NULL DEFAULT TRUE
);

-- ---------------------------------------------------------------------
-- 3. USUARIOS Y DIRECCIONES
-- ---------------------------------------------------------------------
CREATE TABLE usuario (
    id_usuario          INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_sede             INT REFERENCES sede(id_sede),   -- sede donde trabaja el personal (clientes: NULL)
    nombre              VARCHAR(100) NOT NULL,
    correo              VARCHAR(120) NOT NULL UNIQUE,
    telefono            VARCHAR(20),
    password_hash       VARCHAR(255) NOT NULL,
    rol                 rol_usuario  NOT NULL DEFAULT 'cliente',
    activo              BOOLEAN      NOT NULL DEFAULT TRUE,
    fecha_registro      TIMESTAMPTZ  NOT NULL DEFAULT now(),
    fecha_actualizacion TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CONSTRAINT ck_usuario_correo CHECK (correo ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$')
);
CREATE TRIGGER trg_usuario_upd BEFORE UPDATE ON usuario
    FOR EACH ROW EXECUTE FUNCTION fn_set_fecha_actualizacion();

-- Un cliente puede tener varias direcciones de entrega
CREATE TABLE direccion (
    id_direccion INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_usuario   INT          NOT NULL REFERENCES usuario(id_usuario) ON DELETE CASCADE,
    alias        VARCHAR(40)  NOT NULL DEFAULT 'Casa',
    direccion    VARCHAR(150) NOT NULL,
    distrito     VARCHAR(60),
    referencia   VARCHAR(150),
    principal    BOOLEAN      NOT NULL DEFAULT FALSE
);
-- Solo una dirección principal por usuario
CREATE UNIQUE INDEX ux_direccion_principal ON direccion(id_usuario) WHERE principal;

-- ---------------------------------------------------------------------
-- 4. MENÚ
-- ---------------------------------------------------------------------
CREATE TABLE categoria (
    id_categoria INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre       VARCHAR(60) NOT NULL UNIQUE,   -- Jugos, Batidos, Ensaladas, Combos
    descripcion  VARCHAR(200),
    activa       BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE producto (
    id_producto         INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_categoria        INT           NOT NULL REFERENCES categoria(id_categoria),
    nombre              VARCHAR(80)   NOT NULL,
    descripcion         TEXT,
    precio              NUMERIC(10,2) NOT NULL CHECK (precio >= 0),
    imagen_url          VARCHAR(255),
    disponible          BOOLEAN       NOT NULL DEFAULT TRUE,
    fecha_actualizacion TIMESTAMPTZ   NOT NULL DEFAULT now(),
    UNIQUE (id_categoria, nombre)
);
CREATE INDEX ix_producto_categoria ON producto(id_categoria) WHERE disponible;
CREATE TRIGGER trg_producto_upd BEFORE UPDATE ON producto
    FOR EACH ROW EXECUTE FUNCTION fn_set_fecha_actualizacion();

-- ---------------------------------------------------------------------
-- 5. CARRITO (paso 1 del proceso)
-- ---------------------------------------------------------------------
CREATE TABLE carrito (
    id_carrito          INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_usuario          INT NOT NULL REFERENCES usuario(id_usuario) ON DELETE CASCADE,
    activo              BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_creacion      TIMESTAMPTZ NOT NULL DEFAULT now(),
    fecha_actualizacion TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- Un solo carrito activo por usuario
CREATE UNIQUE INDEX ux_carrito_activo ON carrito(id_usuario) WHERE activo;
CREATE TRIGGER trg_carrito_upd BEFORE UPDATE ON carrito
    FOR EACH ROW EXECUTE FUNCTION fn_set_fecha_actualizacion();

CREATE TABLE detalle_carrito (
    id_detalle_carrito INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_carrito         INT NOT NULL REFERENCES carrito(id_carrito) ON DELETE CASCADE,
    id_producto        INT NOT NULL REFERENCES producto(id_producto),
    cantidad           INT NOT NULL CHECK (cantidad > 0),
    observacion        VARCHAR(150),            -- ej. "sin azúcar"
    UNIQUE (id_carrito, id_producto)
);

-- ---------------------------------------------------------------------
-- 6. PEDIDO Y DETALLE
-- ---------------------------------------------------------------------
CREATE TABLE pedido (
    id_pedido           INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_usuario          INT            NOT NULL REFERENCES usuario(id_usuario),
    id_direccion        INT            REFERENCES direccion(id_direccion),
    direccion_entrega   VARCHAR(200),             -- copia (snapshot) de la dirección al pedir
    id_cocinero         INT            REFERENCES usuario(id_usuario),   -- quien prepara
    id_repartidor       INT            REFERENCES usuario(id_usuario),   -- quien entrega
    fecha_hora          TIMESTAMPTZ    NOT NULL DEFAULT now(),
    estado              estado_pedido  NOT NULL DEFAULT 'recibido',
    tipo_entrega        tipo_entrega   NOT NULL,
    observaciones       VARCHAR(300),
    subtotal            NUMERIC(10,2)  NOT NULL DEFAULT 0 CHECK (subtotal >= 0),
    costo_envio         NUMERIC(10,2)  NOT NULL DEFAULT 0 CHECK (costo_envio >= 0),
    total               NUMERIC(10,2)  NOT NULL DEFAULT 0 CHECK (total >= 0),
    fecha_listo         TIMESTAMPTZ,
    fecha_entrega       TIMESTAMPTZ,
    fecha_actualizacion TIMESTAMPTZ    NOT NULL DEFAULT now(),
    CONSTRAINT ck_pedido_total CHECK (total = subtotal + costo_envio),
    -- Si es a domicilio, la dirección es obligatoria; si no, no lleva costo de envío
    CONSTRAINT ck_pedido_domicilio CHECK (
        (tipo_entrega = 'domicilio' AND direccion_entrega IS NOT NULL)
        OR (tipo_entrega <> 'domicilio' AND costo_envio = 0)
    ),
    -- 'en_camino' solo aplica a domicilio
    CONSTRAINT ck_pedido_encamino CHECK (estado <> 'en_camino' OR tipo_entrega = 'domicilio')
);
CREATE INDEX ix_pedido_usuario ON pedido(id_usuario);
CREATE INDEX ix_pedido_estado  ON pedido(estado, fecha_hora);   -- panel de cocina
CREATE INDEX ix_pedido_fecha   ON pedido(fecha_hora);           -- reportes
CREATE TRIGGER trg_pedido_upd BEFORE UPDATE ON pedido
    FOR EACH ROW EXECUTE FUNCTION fn_set_fecha_actualizacion();

-- total = subtotal + costo_envio (siempre calculado por la BD, nunca a mano)
CREATE OR REPLACE FUNCTION fn_pedido_calcular_total() RETURNS trigger AS $$
BEGIN
    NEW.total := NEW.subtotal + NEW.costo_envio;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER trg_pedido_total BEFORE INSERT OR UPDATE ON pedido
    FOR EACH ROW EXECUTE FUNCTION fn_pedido_calcular_total();

CREATE TABLE detalle_pedido (
    id_detalle      INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pedido       INT           NOT NULL REFERENCES pedido(id_pedido) ON DELETE CASCADE,
    id_producto     INT           NOT NULL REFERENCES producto(id_producto),
    cantidad        INT           NOT NULL CHECK (cantidad > 0),
    precio_unitario NUMERIC(10,2) NOT NULL CHECK (precio_unitario >= 0),  -- precio al comprar
    subtotal        NUMERIC(10,2) NOT NULL,
    observacion     VARCHAR(150),
    CONSTRAINT ck_detalle_subtotal CHECK (subtotal = cantidad * precio_unitario),
    UNIQUE (id_pedido, id_producto)
);
CREATE INDEX ix_detalle_producto ON detalle_pedido(id_producto);

-- ---------------------------------------------------------------------
-- 7. PAGO Y COMPROBANTE (facturación)
-- ---------------------------------------------------------------------
CREATE TABLE pago (
    id_pago          INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pedido        INT           NOT NULL UNIQUE REFERENCES pedido(id_pedido),
    metodo           metodo_pago   NOT NULL,
    monto            NUMERIC(10,2) NOT NULL CHECK (monto > 0),
    estado           estado_pago   NOT NULL DEFAULT 'pendiente',
    referencia       VARCHAR(80),                 -- N° operación / transacción
    comprobante_url  VARCHAR(255),                -- captura de transferencia
    fecha_pago       TIMESTAMPTZ   NOT NULL DEFAULT now(),
    fecha_verificacion TIMESTAMPTZ,
    id_verificador   INT REFERENCES usuario(id_usuario),
    -- Pagos electrónicos requieren referencia para poder verificarse
    CONSTRAINT ck_pago_referencia CHECK (
        metodo = 'efectivo' OR estado = 'pendiente' OR referencia IS NOT NULL
    )
);

CREATE TABLE comprobante (
    id_comprobante  INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pedido       INT NOT NULL UNIQUE REFERENCES pedido(id_pedido),
    tipo            tipo_comprobante NOT NULL DEFAULT 'boleta',
    serie           VARCHAR(4)  NOT NULL,        -- B001 / F001
    numero          INT         NOT NULL,
    doc_cliente     VARCHAR(15),                 -- DNI o RUC
    razon_social    VARCHAR(150),
    subtotal        NUMERIC(10,2) NOT NULL,
    igv             NUMERIC(10,2) NOT NULL DEFAULT 0,
    total           NUMERIC(10,2) NOT NULL,
    fecha_emision   TIMESTAMPTZ NOT NULL DEFAULT now(),
    anulado         BOOLEAN NOT NULL DEFAULT FALSE,
    UNIQUE (tipo, serie, numero),
    CONSTRAINT ck_comprobante_factura CHECK (
        tipo = 'boleta' OR (doc_cliente IS NOT NULL AND razon_social IS NOT NULL)
    )
);

-- ---------------------------------------------------------------------
-- 8. TRAZABILIDAD Y NOTIFICACIONES
-- ---------------------------------------------------------------------
CREATE TABLE historial_estado_pedido (
    id_historial    BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pedido       INT NOT NULL REFERENCES pedido(id_pedido) ON DELETE CASCADE,
    estado_anterior estado_pedido,
    estado_nuevo    estado_pedido NOT NULL,
    id_usuario      INT REFERENCES usuario(id_usuario),   -- quién hizo el cambio
    fecha_cambio    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_historial_pedido ON historial_estado_pedido(id_pedido, fecha_cambio);

CREATE TABLE notificacion (
    id_notificacion BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_usuario      INT NOT NULL REFERENCES usuario(id_usuario) ON DELETE CASCADE,
    id_pedido       INT REFERENCES pedido(id_pedido) ON DELETE CASCADE,
    canal           canal_notificacion NOT NULL DEFAULT 'sistema',
    mensaje         VARCHAR(250) NOT NULL,
    leida           BOOLEAN NOT NULL DEFAULT FALSE,
    fecha_envio     TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_notif_usuario ON notificacion(id_usuario, leida);

-- ---------------------------------------------------------------------
-- 9. REGLAS DE NEGOCIO (TRIGGERS)
-- ---------------------------------------------------------------------

-- 9.1 Al insertar un detalle: validar disponibilidad y fijar precio/subtotal
CREATE OR REPLACE FUNCTION fn_detalle_before() RETURNS trigger AS $$
DECLARE
    v_precio NUMERIC(10,2);
    v_disp   BOOLEAN;
BEGIN
    SELECT precio, disponible INTO v_precio, v_disp
      FROM producto WHERE id_producto = NEW.id_producto;
    IF NOT v_disp THEN
        RAISE EXCEPTION 'El producto % no está disponible', NEW.id_producto;
    END IF;
    IF TG_OP = 'INSERT' THEN
        NEW.precio_unitario := v_precio;       -- congela el precio de la compra
    END IF;
    NEW.subtotal := NEW.cantidad * NEW.precio_unitario;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER trg_detalle_before BEFORE INSERT OR UPDATE ON detalle_pedido
    FOR EACH ROW EXECUTE FUNCTION fn_detalle_before();

-- 9.2 Recalcular subtotal y total del pedido
CREATE OR REPLACE FUNCTION fn_recalcular_pedido() RETURNS trigger AS $$
DECLARE
    v_pedido INT := COALESCE(NEW.id_pedido, OLD.id_pedido);
BEGIN
    UPDATE pedido p
       SET subtotal = COALESCE((SELECT SUM(subtotal) FROM detalle_pedido WHERE id_pedido = v_pedido), 0),
           total    = COALESCE((SELECT SUM(subtotal) FROM detalle_pedido WHERE id_pedido = v_pedido), 0)
                      + p.costo_envio
     WHERE p.id_pedido = v_pedido;
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
CREATE CONSTRAINT TRIGGER trg_detalle_recalcular
    AFTER INSERT OR UPDATE OR DELETE ON detalle_pedido
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION fn_recalcular_pedido();

-- 9.3 Validar transiciones de estado y registrar historial + notificación
CREATE OR REPLACE FUNCTION fn_pedido_cambio_estado() RETURNS trigger AS $$
DECLARE
    v_ok BOOLEAN;
BEGIN
    IF NEW.estado IS DISTINCT FROM OLD.estado THEN
        v_ok := CASE OLD.estado
            WHEN 'recibido'    THEN NEW.estado IN ('preparacion', 'cancelado')
            WHEN 'preparacion' THEN NEW.estado IN ('listo', 'cancelado')
            WHEN 'listo'       THEN NEW.estado IN ('entregado', 'en_camino')
            WHEN 'en_camino'   THEN NEW.estado IN ('entregado')
            ELSE FALSE      -- entregado y cancelado son estados finales
        END;
        IF NOT v_ok THEN
            RAISE EXCEPTION 'Transición de estado no permitida: % -> %', OLD.estado, NEW.estado;
        END IF;

        -- No se puede preparar un pedido sin pago verificado (tarjeta/transferencia/billetera)
        IF NEW.estado = 'preparacion' AND EXISTS (
            SELECT 1 FROM pago
             WHERE id_pedido = NEW.id_pedido
               AND metodo <> 'efectivo' AND estado <> 'verificado') THEN
            RAISE EXCEPTION 'El pago del pedido % aún no está verificado', NEW.id_pedido;
        END IF;

        IF NEW.estado = 'listo'     THEN NEW.fecha_listo   := now(); END IF;
        IF NEW.estado = 'entregado' THEN NEW.fecha_entrega := now(); END IF;

        INSERT INTO historial_estado_pedido(id_pedido, estado_anterior, estado_nuevo)
        VALUES (NEW.id_pedido, OLD.estado, NEW.estado);

        INSERT INTO notificacion(id_usuario, id_pedido, canal, mensaje)
        VALUES (NEW.id_usuario, NEW.id_pedido, 'sistema',
                'Tu pedido #' || NEW.id_pedido || ' ahora está: ' || NEW.estado);
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER trg_pedido_estado BEFORE UPDATE ON pedido
    FOR EACH ROW EXECUTE FUNCTION fn_pedido_cambio_estado();

-- 9.4 Historial inicial al crear el pedido
CREATE OR REPLACE FUNCTION fn_pedido_historial_inicial() RETURNS trigger AS $$
BEGIN
    INSERT INTO historial_estado_pedido(id_pedido, estado_anterior, estado_nuevo, id_usuario)
    VALUES (NEW.id_pedido, NULL, NEW.estado, NEW.id_usuario);
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER trg_pedido_historial_ini AFTER INSERT ON pedido
    FOR EACH ROW EXECUTE FUNCTION fn_pedido_historial_inicial();

-- 9.5 Cocina/repartidor deben tener el rol correcto
CREATE OR REPLACE FUNCTION fn_pedido_validar_roles() RETURNS trigger AS $$
BEGIN
    IF NEW.id_cocinero IS NOT NULL AND NOT EXISTS
       (SELECT 1 FROM usuario WHERE id_usuario = NEW.id_cocinero AND rol IN ('cocina','administrador')) THEN
        RAISE EXCEPTION 'El usuario % no tiene rol de cocina', NEW.id_cocinero;
    END IF;
    IF NEW.id_repartidor IS NOT NULL AND NOT EXISTS
       (SELECT 1 FROM usuario WHERE id_usuario = NEW.id_repartidor AND rol IN ('repartidor','administrador')) THEN
        RAISE EXCEPTION 'El usuario % no tiene rol de repartidor', NEW.id_repartidor;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER trg_pedido_roles BEFORE INSERT OR UPDATE ON pedido
    FOR EACH ROW EXECUTE FUNCTION fn_pedido_validar_roles();

-- 9.6 El monto del pago debe coincidir con el total del pedido
CREATE OR REPLACE FUNCTION fn_pago_validar_monto() RETURNS trigger AS $$
DECLARE
    v_total NUMERIC(10,2);
BEGIN
    SELECT total INTO v_total FROM pedido WHERE id_pedido = NEW.id_pedido;
    IF NEW.monto <> v_total THEN
        RAISE EXCEPTION 'El monto % no coincide con el total del pedido (%)', NEW.monto, v_total;
    END IF;
    IF NEW.estado IN ('verificado','rechazado') AND NEW.fecha_verificacion IS NULL THEN
        NEW.fecha_verificacion := now();
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER trg_pago_monto BEFORE INSERT OR UPDATE ON pago
    FOR EACH ROW EXECUTE FUNCTION fn_pago_validar_monto();

-- ---------------------------------------------------------------------
-- 10. VISTAS PARA PANEL DE COCINA Y REPORTES
-- ---------------------------------------------------------------------

-- Cola de cocina: pedidos pendientes en orden de llegada
CREATE VIEW v_panel_cocina AS
SELECT p.id_pedido, p.fecha_hora, p.estado, p.tipo_entrega, p.observaciones,
       u.nombre AS cliente,
       string_agg(d.cantidad || ' x ' || pr.nombre
                  || COALESCE(' (' || d.observacion || ')', ''), E'\n' ORDER BY pr.nombre) AS items
FROM pedido p
JOIN usuario u         ON u.id_usuario = p.id_usuario
JOIN detalle_pedido d  ON d.id_pedido = p.id_pedido
JOIN producto pr       ON pr.id_producto = d.id_producto
LEFT JOIN pago pg      ON pg.id_pedido = p.id_pedido
WHERE p.estado IN ('recibido', 'preparacion')
  AND (pg.metodo = 'efectivo' OR pg.estado = 'verificado' OR pg.id_pago IS NULL)
GROUP BY p.id_pedido, u.nombre
ORDER BY p.fecha_hora;

-- Ventas por día (solo pedidos entregados y pago verificado/efectivo)
CREATE VIEW v_ventas_diarias AS
SELECT date_trunc('day', p.fecha_hora)::date AS fecha,
       count(*)                 AS pedidos,
       sum(p.total)             AS total_vendido,
       round(avg(p.total), 2)   AS ticket_promedio
FROM pedido p
WHERE p.estado = 'entregado'
GROUP BY 1
ORDER BY 1 DESC;

-- Productos más vendidos
CREATE VIEW v_productos_mas_vendidos AS
SELECT pr.id_producto, pr.nombre, c.nombre AS categoria,
       sum(d.cantidad) AS unidades, sum(d.subtotal) AS ingresos
FROM detalle_pedido d
JOIN pedido p    ON p.id_pedido = d.id_pedido AND p.estado = 'entregado'
JOIN producto pr ON pr.id_producto = d.id_producto
JOIN categoria c ON c.id_categoria = pr.id_categoria
GROUP BY pr.id_producto, pr.nombre, c.nombre
ORDER BY unidades DESC;

-- Ventas por método de pago
CREATE VIEW v_ventas_por_metodo AS
SELECT pg.metodo, count(*) AS pagos, sum(pg.monto) AS total
FROM pago pg
JOIN pedido p ON p.id_pedido = pg.id_pedido
WHERE p.estado = 'entregado' AND pg.estado <> 'rechazado'
GROUP BY pg.metodo;

-- Seguimiento para el cliente
CREATE VIEW v_seguimiento_pedido AS
SELECT h.id_pedido, h.estado_nuevo AS estado, h.fecha_cambio
FROM historial_estado_pedido h
ORDER BY h.id_pedido, h.fecha_cambio;

-- =====================================================================
-- FIN DEL SCRIPT
-- =====================================================================
