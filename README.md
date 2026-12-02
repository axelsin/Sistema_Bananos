# Sistema_Bananos

Sistema web de pedidos, facturación e inventario para la juguería Bananos. Cubre los requisitos RF-01 a RF-16; los que están cubiertos solo en parte se indican [más abajo](#alcance).

- **Tecnologías:** PHP 8.3 o superior, Laravel 13, Blade y PostgreSQL (Supabase)
- **Arquitectura:** MVC con DAO
- **Decisiones y reglas:** [docs/plan-implementacion.md](docs/plan-implementacion.md)

> **El Supabase del equipo ya tiene las migraciones 000000 a 000700, y el sistema usa el esquema `public`.** Las tablas que había antes están en `respaldo_public`. **Todos deben descargar la última versión de `desarrollo`**: las anteriores buscan las tablas en `bananos` y ya no funcionan. Antes de ejecutar ahí una migración nueva, avisen al equipo y hagan una copia de seguridad. No vuelvan a ejecutar los seeders ni cambien las migraciones que ya se aplicaron.

## Arquitectura

`Ruta -> Controlador -> interfaz DAO -> DAO Eloquent -> Modelo -> PostgreSQL`

| Carpeta | Contenido |
|---|---|
| `app/Models` | Entidades, relaciones y reglas |
| `app/Enums` | Estados, roles y opciones |
| `app/DAO/Contracts` | Interfaces DAO |
| `app/DAO/Eloquent` | Implementaciones DAO |
| `app/Http` | Controladores, validaciones y permisos |
| `database/sql` | Script del equipo y cambios que piden los RF |
| `resources/views` | Pantallas |
| `routes` | Un archivo de rutas por módulo |

Los controladores no consultan los modelos: usan las interfaces DAO. Cada interfaz se une con su implementación en `DaoServiceProvider`.

| Módulo | Requisitos |
|---|---|
| Acceso y usuarios | RF-01, RF-09 |
| Sedes, carta, carrito y confirmación del pedido | RF-02 a RF-04 |
| Cocina, estados, seguimiento e historial | RF-05 a RF-08 |
| Montos, pagos y comprobantes | RF-10 a RF-12 |
| Reportes | RF-13 |
| Productos, categorías y stock | RF-14 a RF-16 |

## Instalación

Necesitas Composer y PHP con las extensiones `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_pgsql` y `zip`. Node.js solo hace falta para el servidor local rápido.

```sh
git clone -b desarrollo https://github.com/axelsin/Sistema_Bananos.git
cd Sistema_Bananos
composer install
```

Crea el archivo `.env` con `cp .env.example .env` (en PowerShell, `Copy-Item .env.example .env`) y genera la clave:

```sh
php artisan key:generate
```

### Conexión con Supabase

En Supabase, abre **Connect > Session pooler** (puerto 5432) y copia los datos en `.env`:

```env
DB_HOST=
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres.REFERENCIA_DEL_PROYECTO
DB_PASSWORD=
DB_SSLMODE=require
```

- No uses el **Transaction pooler** (puerto 6543).
- No subas `.env` a Git ni compartas la contraseña por chat.
- El sistema no usa la Data API. No expongas los esquemas `laravel` ni `respaldo_public`.

### Base de datos

Ejecuta estos comandos **solo cuando el equipo apruebe la migración**. Si la base ya tiene datos, haz antes una copia de seguridad y comprueba que se pueda restaurar.

```sh
php artisan bananos:preparar-esquemas
php artisan migrate
php artisan db:seed
php artisan bananos:crear-administrador correo@ejemplo.com
```

- Las tablas del sistema quedan en `public`, y las de Laravel, en `laravel`. Las primeras migraciones crean las tablas en `bananos` y la `000700` las pasa a `public`. Si ya había objetos con el mismo nombre, quedan en `respaldo_public`.
- Las migraciones solo avanzan. `migrate:fresh` y otros comandos que borran datos están bloqueados fuera de la base de pruebas local.
- Con `APP_ENV=local`, `db:seed` crea **datos de ejemplo**, incluidos sedes, tarifas de envío, adiciones y stock. Reemplázalos por los reales antes de usar el sistema.
- El último comando crea el primer administrador y pide su contraseña sin mostrarla. Las demás cuentas del personal se crean en **Usuarios**.

### Iniciar el sistema

En Windows, abre `iniciar.cmd` con doble clic y espera a que diga **Listo**. No cierres esa ventana mientras uses el sistema. Luego abre <http://127.0.0.1:8000>. Necesita Node.js 18 o superior y la base de datos migrada. Si PHP no está en el PATH ni en `%USERPROFILE%\dev-tools\php-8.4`, indica su ruta:

```powershell
node herramientas/servidor.mjs --php="C:uta\php.exe"
```

- Inicia 4 procesos de PHP con OPcache, así que una pantalla que se actualiza sola no frena a las demás. Usa los puertos 8000 a 8004 y solo acepta conexiones de esa PC.
- Pon `DB_PERSISTENT=true` en el `.env` de tu PC para que cada proceso mantenga abierta su conexión. Si varios compañeros lo usan a la vez, pueden llegar al límite de conexiones de Supabase. En ese caso, usen `--procesos=2`.
- **Es solo para desarrollo y demostraciones, no para publicar el sistema.**

Sin Node.js también funciona `php artisan serve`, pero en Windows atiende una solicitud a la vez y es más lento.

## Pruebas

```sh
php artisan test
```

Las pruebas que necesitan PostgreSQL se omiten si no encuentran la base local. **Que se omitan no significa que pasen.** Para ejecutarlas, usa una base solo para pruebas en `127.0.0.1:5433`, con `bananos_test` como nombre de la base, usuario y contraseña. Ese usuario debe ser dueño de la base. **Las pruebas borran y vuelven a crear sus tablas.**

Para que fallen si no hay base de datos, en lugar de omitirse:

```sh
BANANOS_EXIGIR_BD=1 php artisan test
```

En PowerShell: `$env:BANANOS_EXIGIR_BD = '1'; php artisan test; Remove-Item Env:BANANOS_EXIGIR_BD`

**Nunca ejecuten las pruebas en Supabase.** Los datos de conexión de las pruebas están fijados en `phpunit.xml`, y las pruebas se detienen si la base no es local.

## Alcance

- **RF-11 (parcial):** caja o un administrador verifica los pagos a mano. No hay conexión con bancos, Yape, Plin ni una pasarela de pago.
- **RF-12 (parcial):** las boletas y facturas son de demostración y **no tienen validez tributaria**. No se envían a SUNAT.
- **OE-02 de inventario (parcial):** se controla el stock de productos, no el de insumos.
- **Tiempo real:** las pantallas consultan los cambios cada pocos segundos, sin websockets.
- **Delivery:** solo se paga con Yape o Plin. Efectivo y tarjeta se aceptan solo en el local.

## Seguridad en Supabase

- El sistema no usa la Data API. Si nadie más la usa, desactívenla en **Integrations > Data API**.
- **`public` y `laravel`:** todas las tablas tienen RLS y los roles de la API (`anon` y `authenticated`) no tienen permisos. Las migraciones que creen tablas también deben activar RLS.
- **`respaldo_public`:** la API no puede entrar. Guarda las tablas anteriores y el sistema no las usa. [database/sql/seguridad_public.sql](database/sql/seguridad_public.sql) se ejecutó en esas tablas antes de moverlas.
- No usen la clave `service_role` ni las claves secretas en el navegador, y no las suban a Git. Esas claves se saltan RLS.

## Antes de publicar

- Configura `APP_ENV=production`, `APP_DEBUG=false`, HTTPS y `SESSION_SECURE_COOKIE=true`.
- Si el hosting usa un proxy, configúralo en Laravel como proxy de confianza. Si no, todos los usuarios podrían compartir los límites de intentos.
- Registra los datos reales y prueba las descargas en Excel y PDF con la memoria del hosting.
- Prueba un pedido de recojo y otro a domicilio, desde el menú hasta la entrega.
