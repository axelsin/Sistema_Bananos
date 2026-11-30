# Plan de implementación: Sistema Bananos

Este plan une el script SQL del equipo y los requisitos RF-01 a RF-16 del documento. Si dos fuentes se contradicen, la decisión está aquí. El diagrama de arquitectura queda fuera: se hará después, a partir de las clases.

## 1. Arquitectura

Laravel 13, PHP 8.4 y Blade, con MVC + DAO. Supabase se usa solo como PostgreSQL, a través de PDO.

`Ruta -> Controlador -> interfaz DAO -> DAO Eloquent -> Modelo -> PostgreSQL`

| Carpeta | Contenido |
|---|---|
| `app/Models` | Entidades, relaciones y reglas puras (por ejemplo, el IGV) |
| `app/Enums` | Enums con los mismos valores y orden que en PostgreSQL |
| `app/DAO/Contracts` | Interfaces: `PedidoDAO`, `PagoDAO`... |
| `app/DAO/Eloquent` | Implementaciones: `EloquentPedidoDAO`, `EloquentPagoDAO`... |
| `app/Providers/DaoServiceProvider.php` | Une cada interfaz con su implementación |
| `app/Http` | Controladores, Form Requests y middleware |

- Los controladores no consultan modelos y las rutas no usan *route model binding*. La única excepción es el login, que usa el proveedor de autenticación de Laravel.
- No hay capas Service ni Repository. Las operaciones que tocan varias tablas son métodos DAO transaccionales.
- Dependencias entre DAO, sin ciclos: `PagoDAO` usa los DAO de pedido, inventario, comprobante y notificación. `PedidoDAO` y `ProductoDAO` pueden usar `InventarioDAO`. `InventarioDAO` no depende de ningún otro.
- El login usa sesiones y bcrypt. El documento menciona JWT, que no hace falta con Blade.

## 2. Base de datos

El esquema `public` contiene las tablas del sistema, y el esquema `laravel`, las del framework (migraciones, sesiones y caché). Las primeras migraciones crean las tablas en `bananos` y la `000700` las pasa a `public`. Todas tienen RLS, y los roles de la Data API de Supabase no tienen permisos sobre ellas.

1. `bananos:preparar-esquemas` crea los dos esquemas si no existen. Se ejecuta antes de `migrate`.
2. La migración base carga `database/sql/bananos_base.sql`: el script del equipo sin `DROP SCHEMA`, `CREATE SCHEMA`, `SET search_path` ni los datos iniciales. Si encuentra una instalación parcial, se detiene sin cambiar nada.
3. Otra migración, fuera de una transacción, añade los valores nuevos a los enums.
4. Las siguientes añaden las tablas y columnas de los RF y actualizan las funciones y vistas.

Las migraciones solo avanzan: `down()` lanza un error para no borrar datos. Los comandos destructivos, como `migrate:fresh`, solo funcionan en una base de pruebas local.

### Cambios respecto al script

| Elemento | Cambio | RF |
|---|---|---|
| `rol_usuario` | Se añade `caja` | 01, 06, 09 |
| `estado_pedido` | Se añade `pendiente_pago`, que pasa a ser el estado inicial | 04, 11 |
| `sede` | `tarifa_envio` | 10 |
| `categoria` | `orden` | 14 |
| `producto` | `permite_azucar`, `permite_leche`, `permite_adiciones` | 03 |
| `adicion`, `detalle_carrito_adicion`, `detalle_pedido_adicion` | Tablas nuevas. La del pedido guarda el nombre y el precio de cada adición al comprar | 03 |
| `carrito` | `id_sede` | 02 |
| `detalle_carrito` | Azúcar, leche y `clave_personalizacion`. El `UNIQUE` incluye esa clave | 03 |
| `pedido` | `id_sede`, `id_carrito` único, `fecha_recibido`, `motivo_cancelacion` y `direccion_entrega` de 400 caracteres | 04 a 08 |
| `detalle_pedido` | Azúcar, leche, `precio_adiciones` y `nombre_producto`. Se quita el `UNIQUE` por producto | 03, 12 |
| `pago` | `billetera` (Yape o Plin), `intento`, `motivo_rechazo`, `fecha_reembolso` y datos del comprobante solicitado | 11, 12 |
| `historial_pago` | Tabla nueva con todos los intentos y decisiones | 11 |
| `serie_comprobante` | Tabla nueva con un contador por sede y tipo | 12 |
| `comprobante` | Fecha, motivo y usuario de la anulación | 12 |
| `inventario`, `movimiento_inventario` | Tablas nuevas de stock por sede y sus movimientos | 15, 16 |
| `producto_imagen` | Tabla nueva. Las imágenes no se pierden al volver a desplegar | 14 |
| `notificacion` | `estado` del pedido | 07 |

### Reglas en PostgreSQL

- Un pedido nuevo empieza en `pendiente_pago`, con una sede activa que ya no cambia. Los pedidos anteriores sin sede pueden recibir una sola vez la suya.
- Pasar a `recibido` o `preparacion` exige un pago `verificado`, también en efectivo.
- Un pedido a domicilio pasa de `listo` a `en_camino`, y los demás, de `listo` a `entregado`.
- `fecha_recibido` usa `clock_timestamp()` y define el orden de la cocina.
- El precio de una línea es `cantidad * (precio_unitario + precio_adiciones)`, con los precios leídos en el servidor.
- Los triggers escriben el historial de estados y las notificaciones de cambio de estado; PHP no los duplica. El usuario que hace el cambio se toma de `bananos.id_usuario`, una variable que solo dura la transacción.
- Todas las funciones fijan `search_path = public, pg_temp`.
- Al crear un pedido, antes del commit se ejecuta `SET CONSTRAINTS public.trg_detalle_recalcular IMMEDIATE` y se recarga el modelo. Sin esto, el total seguiría en 0 hasta el commit.

## 3. Procesos

### Pedidos (RF-01 a RF-09)

`pendiente_pago -> recibido -> preparacion -> listo -> [en_camino] -> entregado`

| Cambio | Quién puede hacerlo |
|---|---|
| `pendiente_pago -> recibido` | Solo la confirmación del pago |
| `pendiente_pago -> cancelado` | Cliente dueño del pedido, caja de la sede o administrador. No si hay un pago electrónico en revisión |
| `recibido -> cancelado` | Administrador, con motivo y reembolso |
| `recibido -> preparacion -> listo` | Cocina de la sede o administrador |
| `listo -> entregado` (recojo o local) | Caja de la sede o administrador |
| `listo -> en_camino -> entregado` (domicilio) | Repartidor de la sede que tomó el pedido, o administrador |

La aplicación no permite cancelar un pedido cuando ya empezó la preparación.

- El registro público solo crea clientes. El administrador crea las cuentas del personal. Siempre debe quedar al menos un administrador activo.
- Caja, cocina y reparto solo ven su sede. El administrador ve todas. Cada cliente solo ve lo suyo.
- Al cambiar de sede se conserva el carrito y se vuelve a revisar la disponibilidad.
- `UNIQUE(pedido.id_carrito)` evita crear dos pedidos si el cliente confirma dos veces.
- Las pantallas se actualizan con consultas periódicas, no con websockets: cocina y seguimiento cada 5 s.
- Las fechas usan la zona horaria `America/Lima`.

### Facturación (RF-10 a RF-13)

- **IGV:** los precios y el envío ya lo incluyen. Se calcula en céntimos enteros: `base = intdiv(total * 100 + 59, 118)` e `IGV = total - base`. Por ejemplo, 29.00 = 24.58 + 4.42.
- **Pagos:** Yape y Plin sirven para cualquier tipo de entrega. Efectivo y tarjeta, solo en el local, para que todo pedido se pague antes de prepararlo. Caja o un administrador verifica cada pago. Nunca se piden ni guardan datos de tarjeta, solo el número de operación.
- **Corrección:** un pago rechazado se corrige en la misma fila. Aumenta `intento`, y `historial_pago` guarda cada paso.
- **Confirmación:** una sola transacción, que se puede repetir sin duplicar nada. Verifica el pago, descuenta el stock, pasa el pedido a `recibido` y emite el comprobante. Si algo falla, se deshace todo.
- **Comprobantes:** son de demostración, **sin validez tributaria** y sin conexión con SUNAT. Usan las series `DB01` a `DB07` y `DF01` a `DF07`.
- **Reportes:** muestran la recaudación por día, sede, producto (más el envío) y método de pago. Los tres desgloses deben dar el mismo total. Los reembolsos se restan el día en que se hacen.

### Inventario (RF-14 a RF-16)

- El stock se cuenta en unidades que cada sede puede vender. No se controlan insumos ni recetas. Los combos tienen su propio stock y las adiciones no descuentan.
- Si no hay registro de inventario, el stock es 0. Se puede pedir un producto si la sede y la categoría están activas, `producto.disponible` es verdadero y alcanza el stock para la suma de sus líneas.
- Que se agote en una sede nunca cambia `producto.disponible`, porque afectaría a las demás.
- El pedido no reserva stock: se descuenta al confirmar el pago. Cancelar desde `recibido` lo devuelve una sola vez.
- Solo `InventarioDAO` cambia el stock, y cada cambio deja un movimiento.
- La alerta de stock mínimo se calcula al consultar; no se guarda.

### Orden de bloqueo

`carrito -> pedido -> pago -> inventario (por id_inventario) -> serie_comprobante`

Todos los DAO siguen este orden, omiten las filas que no necesitan y vuelven a comprobar el estado después de bloquear. No se puede capturar un error de PostgreSQL y seguir en la misma transacción.

## 4. Orden de trabajo

1. Base: configuración, migraciones, enums, modelos, DAO base, seeders y seguridad de las pruebas.
2. Inventario: descuento y devolución, porque la confirmación del pago los necesita.
3. Pedidos y facturación, conectados por `pendiente_pago -> recibido`.
4. Pantallas, reportes y pruebas completas.

Las pruebas con base de datos necesitan PostgreSQL, porque SQLite no puede ejecutar los triggers. **Nunca se usa el Supabase del equipo para probar.**

## 5. Cobertura parcial

| Requisito | Qué falta |
|---|---|
| RF-11 | Validación automática con un banco, Yape, Plin o una pasarela, y pagos con tarjeta en línea |
| RF-12 | Emisión electrónica real: firma, envío a SUNAT y constancia de recepción |
| Inventario, OE-02 | Control de insumos como frutas, lácteos y envases |

## 6. Por confirmar con el equipo

Mientras tanto se usan valores de ejemplo, marcados como tales:

- Nombres y direcciones de las 7 sedes, y tarifa de envío de cada una.
- Opciones de azúcar y leche, adiciones, precios y productos que las permiten. **Las opciones deben confirmarse antes de migrar Supabase**, porque PostgreSQL no permite quitar valores de un enum.
- Si se mantiene la regla de no aceptar efectivo en los pedidos a domicilio.
- Si caja debe registrar pedidos en mostrador. La Tabla 2 lo menciona, pero ningún RF lo pide.
- Las secciones "Reglas de negocio" e "Historias de usuario", que figuran en el índice pero no aparecen en el texto exportado del documento.
