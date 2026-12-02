-- =====================================================================
--  Tablas y columnas que piden los RF y que no están en el script base.
--  Las reglas nuevas son válidas para las filas que ya existan.
-- =====================================================================

-- ---------------------------------------------------------------------
-- TIPOS
-- ---------------------------------------------------------------------
-- Valores de ejemplo: confirmarlos antes de migrar Supabase (los enums no permiten quitar valores)
CREATE TYPE bananos.nivel_azucar AS ENUM ('sin_azucar', 'poca', 'normal', 'extra');
CREATE TYPE bananos.tipo_leche   AS ENUM ('entera', 'descremada', 'deslactosada', 'vegetal');
CREATE TYPE bananos.billetera    AS ENUM ('yape', 'plin');
CREATE TYPE bananos.tipo_movimiento_inventario AS ENUM
    ('inicial', 'reposicion', 'merma', 'ajuste', 'venta', 'devolucion');

-- ---------------------------------------------------------------------
-- SEDES, USUARIOS Y MENÚ (RF-01, RF-03, RF-10, RF-14)
-- ---------------------------------------------------------------------
ALTER TABLE bananos.sede
    ADD COLUMN tarifa_envio NUMERIC(10,2) NOT NULL DEFAULT 0
        CONSTRAINT ck_sede_tarifa_envio CHECK (tarifa_envio >= 0);

-- Los nombres y correos no se repiten aunque cambien las mayúsculas
CREATE UNIQUE INDEX ux_usuario_correo_ci   ON bananos.usuario(lower(correo));
CREATE UNIQUE INDEX ux_categoria_nombre_ci ON bananos.categoria(lower(nombre));
CREATE UNIQUE INDEX ux_producto_nombre_ci  ON bananos.producto(id_categoria, lower(nombre));

ALTER TABLE bananos.categoria
    ADD COLUMN orden SMALLINT NOT NULL DEFAULT 0
        CONSTRAINT ck_categoria_orden CHECK (orden >= 0);

ALTER TABLE bananos.producto
    ADD COLUMN permite_azucar    BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN permite_leche     BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN permite_adiciones BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE bananos.adicion (
    id_adicion INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nombre     VARCHAR(60)   NOT NULL UNIQUE,
    precio     NUMERIC(10,2) NOT NULL CHECK (precio >= 0),
    activa     BOOLEAN       NOT NULL DEFAULT TRUE
);

-- Las imágenes se guardan en la base: el disco del hosting puede ser temporal
CREATE TABLE bananos.producto_imagen (
    id_producto INT PRIMARY KEY REFERENCES bananos.producto(id_producto) ON DELETE CASCADE,
    contenido   BYTEA NOT NULL CHECK (octet_length(contenido) BETWEEN 1 AND 1048576),
    mime        VARCHAR(20) NOT NULL CHECK (mime IN ('image/jpeg', 'image/png', 'image/webp')),
    hash        CHAR(64) NOT NULL
);

-- ---------------------------------------------------------------------
-- CARRITO (RF-02, RF-03)
-- ---------------------------------------------------------------------
-- NULL solo en carritos anteriores
ALTER TABLE bananos.carrito ADD COLUMN id_sede INT REFERENCES bananos.sede(id_sede);

-- La clave resume la personalización: las líneas iguales se juntan y las distintas no.
-- 'legado' nunca coincide con una clave nueva (SHA-256).
ALTER TABLE bananos.detalle_carrito
    ADD COLUMN nivel_azucar bananos.nivel_azucar,
    ADD COLUMN tipo_leche   bananos.tipo_leche,
    ADD COLUMN clave_personalizacion VARCHAR(64) NOT NULL DEFAULT 'legado';
ALTER TABLE bananos.detalle_carrito ALTER COLUMN clave_personalizacion DROP DEFAULT;
ALTER TABLE bananos.detalle_carrito DROP CONSTRAINT detalle_carrito_id_carrito_id_producto_key;
ALTER TABLE bananos.detalle_carrito ADD CONSTRAINT uq_detalle_carrito_personalizacion
    UNIQUE (id_carrito, id_producto, clave_personalizacion);

CREATE TABLE bananos.detalle_carrito_adicion (
    id_detalle_carrito INT NOT NULL REFERENCES bananos.detalle_carrito(id_detalle_carrito) ON DELETE CASCADE,
    id_adicion         INT NOT NULL REFERENCES bananos.adicion(id_adicion),
    PRIMARY KEY (id_detalle_carrito, id_adicion)
);
CREATE INDEX ix_detalle_carrito_adicion ON bananos.detalle_carrito_adicion(id_adicion);

-- ---------------------------------------------------------------------
-- PEDIDO (RF-03 a RF-08)
-- ---------------------------------------------------------------------
ALTER TABLE bananos.pedido
    -- NULL solo en pedidos anteriores: trg_pedido_sede la exige en los nuevos
    ADD COLUMN id_sede INT REFERENCES bananos.sede(id_sede),
    -- Un carrito genera como máximo un pedido, aunque se confirme dos veces
    ADD COLUMN id_carrito INT CONSTRAINT uq_pedido_carrito UNIQUE REFERENCES bananos.carrito(id_carrito),
    ADD COLUMN fecha_recibido TIMESTAMPTZ,            -- pago confirmado: orden de la cocina
    ADD COLUMN motivo_cancelacion VARCHAR(200),
    ALTER COLUMN direccion_entrega TYPE VARCHAR(400), -- dirección + distrito + referencia
    ALTER COLUMN estado SET DEFAULT 'pendiente_pago';
CREATE INDEX ix_pedido_sede_estado ON bananos.pedido(id_sede, estado, fecha_recibido);
CREATE INDEX ix_pedido_sede_fecha  ON bananos.pedido(id_sede, fecha_hora DESC, id_pedido DESC);

-- Sin UNIQUE por producto: el mismo producto puede llevar personalizaciones distintas.
-- Por eso el stock se descuenta sumando las líneas de cada producto.
ALTER TABLE bananos.detalle_pedido
    ADD COLUMN nombre_producto  VARCHAR(80),          -- nombre al comprar
    ADD COLUMN nivel_azucar     bananos.nivel_azucar,
    ADD COLUMN tipo_leche       bananos.tipo_leche,
    ADD COLUMN precio_adiciones NUMERIC(10,2) NOT NULL DEFAULT 0  -- por unidad
        CONSTRAINT ck_detalle_precio_adiciones CHECK (precio_adiciones >= 0);
ALTER TABLE bananos.detalle_pedido DROP CONSTRAINT detalle_pedido_id_pedido_id_producto_key;
ALTER TABLE bananos.detalle_pedido DROP CONSTRAINT ck_detalle_subtotal;
ALTER TABLE bananos.detalle_pedido ADD CONSTRAINT ck_detalle_subtotal
    CHECK (subtotal = cantidad * (precio_unitario + precio_adiciones));
CREATE INDEX ix_detalle_pedido ON bananos.detalle_pedido(id_pedido);

CREATE TABLE bananos.detalle_pedido_adicion (
    id_detalle      INT NOT NULL REFERENCES bananos.detalle_pedido(id_detalle) ON DELETE CASCADE,
    id_adicion      INT NOT NULL REFERENCES bananos.adicion(id_adicion),
    nombre          VARCHAR(60)   NOT NULL,                              -- nombre al comprar
    precio_unitario NUMERIC(10,2) NOT NULL CHECK (precio_unitario >= 0), -- precio al comprar
    PRIMARY KEY (id_detalle, id_adicion)
);
CREATE INDEX ix_detalle_pedido_adicion ON bananos.detalle_pedido_adicion(id_adicion);

ALTER TABLE bananos.notificacion ADD COLUMN estado bananos.estado_pedido;

-- ---------------------------------------------------------------------
-- PAGO Y COMPROBANTE (RF-11, RF-12)
-- ---------------------------------------------------------------------
-- tipo_comprobante, doc_cliente y razon_social guardan lo que pidió el cliente
-- hasta que se emite el comprobante.
ALTER TABLE bananos.pago
    ADD COLUMN billetera        bananos.billetera,
    ADD COLUMN intento          INT NOT NULL DEFAULT 1
        CONSTRAINT ck_pago_intento CHECK (intento > 0),
    ADD COLUMN motivo_rechazo   VARCHAR(250),
    ADD COLUMN fecha_reembolso  TIMESTAMPTZ,
    ADD COLUMN tipo_comprobante bananos.tipo_comprobante NOT NULL DEFAULT 'boleta',
    ADD COLUMN doc_cliente      VARCHAR(15),
    ADD COLUMN razon_social     VARCHAR(150);

-- fn_pago_validar_monto exige la billetera en los pagos nuevos; los anteriores no la tienen
ALTER TABLE bananos.pago
    ADD CONSTRAINT ck_pago_billetera CHECK (billetera IS NULL OR metodo = 'billetera_digital'),
    ADD CONSTRAINT ck_pago_reembolso CHECK (fecha_reembolso IS NULL OR estado = 'reembolsado'),
    ADD CONSTRAINT ck_pago_factura CHECK (
        tipo_comprobante = 'boleta' OR (doc_cliente IS NOT NULL AND razon_social IS NOT NULL)
    );

-- Un pago rechazado puede no tener número de operación (por ejemplo, una tarjeta denegada)
ALTER TABLE bananos.pago DROP CONSTRAINT ck_pago_referencia;
ALTER TABLE bananos.pago ADD CONSTRAINT ck_pago_referencia CHECK (
    metodo = 'efectivo' OR estado IN ('pendiente', 'rechazado') OR referencia IS NOT NULL
);

-- Una operación de Yape o Plin solo puede confirmar un pago
CREATE UNIQUE INDEX ux_pago_billetera_referencia ON bananos.pago(billetera, referencia)
    WHERE metodo = 'billetera_digital' AND estado IN ('verificado', 'reembolsado');
CREATE INDEX ix_pago_verificacion ON bananos.pago(fecha_verificacion);
CREATE INDEX ix_pago_reembolso    ON bananos.pago(fecha_reembolso);

-- Solo se agregan filas: una por cada intento o decisión
CREATE TABLE bananos.historial_pago (
    id_historial_pago BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_pago         INT NOT NULL REFERENCES bananos.pago(id_pago),
    estado_anterior bananos.estado_pago,              -- NULL en el primer registro
    estado_nuevo    bananos.estado_pago NOT NULL,
    intento         INT NOT NULL CHECK (intento > 0),
    metodo          bananos.metodo_pago NOT NULL,
    billetera       bananos.billetera,
    referencia      VARCHAR(80),
    comprobante_url VARCHAR(255),
    motivo          VARCHAR(250),
    id_usuario      INT REFERENCES bananos.usuario(id_usuario),
    fecha_cambio    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_historial_pago ON bananos.historial_pago(id_pago, id_historial_pago);

-- El número se obtiene bloqueando esta fila; nunca con MAX(numero) + 1
CREATE TABLE bananos.serie_comprobante (
    id_serie      INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_sede       INT NOT NULL REFERENCES bananos.sede(id_sede),
    tipo          bananos.tipo_comprobante NOT NULL,
    serie         VARCHAR(4) NOT NULL,
    ultimo_numero INT NOT NULL DEFAULT 0 CHECK (ultimo_numero >= 0),
    CONSTRAINT uq_serie_sede_tipo  UNIQUE (id_sede, tipo),
    CONSTRAINT uq_serie_tipo_serie UNIQUE (tipo, serie)
);

ALTER TABLE bananos.comprobante
    ADD COLUMN fecha_anulacion      TIMESTAMPTZ,
    ADD COLUMN motivo_anulacion     VARCHAR(250),
    ADD COLUMN id_usuario_anulacion INT REFERENCES bananos.usuario(id_usuario),
    ADD CONSTRAINT ck_comprobante_anulacion CHECK (
        anulado OR (fecha_anulacion IS NULL AND motivo_anulacion IS NULL AND id_usuario_anulacion IS NULL)
    );

-- ---------------------------------------------------------------------
-- INVENTARIO (RF-15, RF-16)
-- ---------------------------------------------------------------------
-- Unidades que cada sede puede vender. Si no hay fila, el stock es 0.
CREATE TABLE bananos.inventario (
    id_inventario       INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_sede             INT NOT NULL REFERENCES bananos.sede(id_sede),
    id_producto         INT NOT NULL REFERENCES bananos.producto(id_producto),
    stock               INT NOT NULL DEFAULT 0,
    stock_minimo        INT NOT NULL DEFAULT 5,
    fecha_actualizacion TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT uq_inventario_sede_producto UNIQUE (id_sede, id_producto),
    CONSTRAINT ck_inventario_stock  CHECK (stock >= 0),
    CONSTRAINT ck_inventario_minimo CHECK (stock_minimo >= 0)
);
CREATE INDEX ix_inventario_producto ON bananos.inventario(id_producto);
CREATE TRIGGER trg_inventario_upd BEFORE UPDATE ON bananos.inventario
    FOR EACH ROW EXECUTE FUNCTION bananos.fn_set_fecha_actualizacion();

-- Cada cambio de stock deja un movimiento, así que stock = SUM(cantidad)
CREATE TABLE bananos.movimiento_inventario (
    id_movimiento    BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    id_inventario    INT NOT NULL REFERENCES bananos.inventario(id_inventario),
    tipo             bananos.tipo_movimiento_inventario NOT NULL,
    cantidad         INT NOT NULL,                      -- positiva si entra, negativa si sale
    stock_resultante INT NOT NULL CHECK (stock_resultante >= 0),
    id_pedido        INT REFERENCES bananos.pedido(id_pedido),
    id_usuario       INT REFERENCES bananos.usuario(id_usuario),
    motivo           VARCHAR(200),
    clave_operacion  UUID UNIQUE,                       -- evita repetir un cambio manual
    fecha_hora       TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT ck_mov_signo CHECK (
           (tipo IN ('inicial', 'reposicion', 'devolucion') AND cantidad > 0)
        OR (tipo IN ('venta', 'merma') AND cantidad < 0)
        OR (tipo = 'ajuste' AND cantidad <> 0)
    ),
    CONSTRAINT ck_mov_pedido CHECK (
        (tipo IN ('venta', 'devolucion')) = (id_pedido IS NOT NULL)
    ),
    CONSTRAINT ck_mov_manual CHECK (
        tipo NOT IN ('reposicion', 'merma', 'ajuste')
        OR (id_usuario IS NOT NULL AND clave_operacion IS NOT NULL
            AND motivo IS NOT NULL AND btrim(motivo) <> '')
    )
);
-- Cada pedido descuenta y devuelve una sola vez
CREATE UNIQUE INDEX ux_mov_pedido_inventario_tipo
    ON bananos.movimiento_inventario(id_pedido, id_inventario, tipo) WHERE id_pedido IS NOT NULL;
CREATE UNIQUE INDEX ux_mov_inicial
    ON bananos.movimiento_inventario(id_inventario) WHERE tipo = 'inicial';
CREATE INDEX ix_mov_inventario
    ON bananos.movimiento_inventario(id_inventario, id_movimiento DESC);
