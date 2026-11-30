// Servidor local rápido, solo para desarrollo y demostraciones. Necesita Node.js 18 o superior.
//
//   node herramientas/servidor.mjs
//   node herramientas/servidor.mjs --php="C:\ruta\php.exe" --puerto=8000 --procesos=4
//
// "php artisan serve" atiende una solicitud a la vez en Windows. Este servidor usa varios
// procesos de PHP con OPcache y reparte las solicitudes entre ellos. Con DB_PERSISTENT=true,
// cada proceso mantiene abierta una conexión con la base. Solo acepta conexiones de esta PC.

import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const raiz = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const publico = path.join(raiz, 'public');
const enrutador = path.join(raiz, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const HOST = '127.0.0.1';

const opciones = Object.fromEntries(process.argv.slice(2).map((texto) => {
    const [, nombre, valor] = texto.match(/^--([a-z]+)=(.+)$/) ?? [];
    if (!nombre) {
        salir(`Opción no válida: ${texto}`);
    }
    return [nombre, valor];
}));
const php = opciones.php ?? process.env.PHP_BINARY ?? 'php';
const puerto = entero('puerto', 8000, 1024, 65000);
const procesos = entero('procesos', 4, 1, 8);

function entero(nombre, porDefecto, minimo, maximo) {
    const valor = Number(opciones[nombre] ?? porDefecto);
    if (!Number.isInteger(valor) || valor < minimo || valor > maximo) {
        salir(`--${nombre} debe ser un número entre ${minimo} y ${maximo}.`);
    }
    return valor;
}

function salir(mensaje) {
    console.error(mensaje);
    process.exit(1);
}

if (!fs.existsSync(enrutador)) {
    salir('Falta la carpeta vendor. Ejecuta "composer install".');
}
const revision = spawnSync(php, ['-r', 'echo PHP_VERSION, "|", (int) extension_loaded("Zend OPcache");'], { encoding: 'utf8' });
if (revision.error || revision.status !== 0) {
    salir('No se encontró PHP. Indica su ruta con --php="C:\\ruta\\php.exe".');
}
const [version, conOpcache] = revision.stdout.trim().split('\n').pop().split('|');

const trabajadores = Array.from({ length: procesos }, (_, i) => ({ puerto: puerto + 1 + i, activas: 0, proceso: null, caidas: 0 }));
let cerrando = false;

function iniciar(trabajador) {
    const argumentos = [
        ...(conOpcache === '1' ? [] : ['-d', 'zend_extension=opcache']),
        '-d', 'opcache.enable=1',
        // Un identificador por proceso evita conflictos de memoria compartida en Windows.
        '-d', `opcache.cache_id=bananos${trabajador.puerto}`,
        '-d', 'opcache.max_accelerated_files=20000',
        // Los cambios en el código se detectan en un máximo de 2 segundos.
        '-d', 'opcache.validate_timestamps=1',
        '-d', 'opcache.revalidate_freq=2',
        '-S', `${HOST}:${trabajador.puerto}`,
        '-t', publico,
        enrutador,
    ];
    trabajador.proceso = spawn(php, argumentos, { cwd: publico, stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
    trabajador.proceso.stderr.on('data', (datos) => {
        for (const linea of String(datos).split('\n')) {
            // Oculta el registro de cada solicitud y muestra solo los errores.
            if (/(Fatal|Warning|Failed|error)/i.test(linea) && !/\[[1-4]\d\d\]/.test(linea)) {
                console.error(`[${trabajador.puerto}] ${linea.trim()}`);
            }
        }
    });
    trabajador.proceso.on('exit', () => {
        if (cerrando) {
            return;
        }
        trabajador.caidas += 1;
        if (trabajador.caidas > 5) {
            console.error(`El proceso del puerto ${trabajador.puerto} se cerró varias veces. ¿El puerto está ocupado?`);
            cerrar(1);
            return;
        }
        setTimeout(() => iniciar(trabajador), 500);
    });
}

function elegir() {
    return trabajadores.reduce((a, b) => (b.activas < a.activas ? b : a));
}

function reenviar(solicitud, respuesta) {
    const trabajador = elegir();
    let terminado = false;
    trabajador.activas += 1;
    const terminar = () => {
        if (!terminado) {
            terminado = true;
            trabajador.activas -= 1;
        }
    };

    const interna = http.request({
        host: HOST,
        port: trabajador.puerto,
        method: solicitud.method,
        path: solicitud.url,
        // Conserva "Host": Laravel lo usa para crear los enlaces.
        headers: { ...solicitud.headers, connection: 'close' },
        agent: false,
    }, (interior) => {
        const cabeceras = { ...interior.headers };
        delete cabeceras.connection;
        respuesta.writeHead(interior.statusCode, cabeceras);
        interior.pipe(respuesta);
    });
    interna.on('error', () => {
        // No se reintenta: un POST podría guardarse dos veces.
        if (respuesta.headersSent) {
            respuesta.destroy();
        } else {
            respuesta.writeHead(502, { 'Content-Type': 'text/plain; charset=utf-8' });
            respuesta.end('El servidor se está iniciando. Espera unos segundos y actualiza la página.');
        }
    });
    respuesta.on('close', () => {
        terminar();
        // Si el usuario cancela una consulta, se cierra. Un envío continúa hasta terminar.
        if (!respuesta.writableFinished && ['GET', 'HEAD'].includes(solicitud.method)) {
            interna.destroy();
        }
    });
    solicitud.pipe(interna);
}

// Hace una consulta de solo lectura en cada proceso para abrir su conexión y cargar el código.
function preparar(trabajador, ruta, intentos = 40) {
    return new Promise((listo) => {
        const probar = (quedan) => {
            const prueba = http.get({ host: HOST, port: trabajador.puerto, path: ruta, agent: false, timeout: 30000 }, (r) => {
                r.resume();
                r.on('end', () => listo(r.statusCode < 500));
            });
            prueba.on('timeout', () => prueba.destroy(new Error('sin respuesta')));
            prueba.on('error', () => (quedan > 0 && !cerrando ? setTimeout(() => probar(quedan - 1), 250) : listo(false)));
        };
        probar(intentos);
    });
}

function cerrar(codigo = 0) {
    if (cerrando) {
        return;
    }
    cerrando = true;
    trabajadores.forEach((t) => t.proceso?.kill());
    process.exit(codigo);
}
process.on('SIGINT', () => cerrar());
process.on('SIGTERM', () => cerrar());
process.on('SIGHUP', () => cerrar());
process.on('exit', () => trabajadores.forEach((t) => t.proceso?.kill()));

const servidor = http.createServer(reenviar);
servidor.on('error', (error) => {
    console.error(error.code === 'EADDRINUSE'
        ? `El puerto ${puerto} está ocupado. Cierra "php artisan serve" o usa otro con --puerto=8100.`
        : error.message);
    cerrar(1);
});
servidor.listen(puerto, HOST, async () => {
    trabajadores.forEach(iniciar);
    console.log(`PHP ${version} con OPcache: iniciando ${procesos} procesos...`);
    const listos = [];
    for (const trabajador of trabajadores) {
        listos.push(await preparar(trabajador, '/sedes/1/disponibilidad') && await preparar(trabajador, '/login'));
    }
    if (!listos.every(Boolean)) {
        console.error('Algún proceso no respondió bien. Revisa la conexión con la base y storage/logs/laravel.log.');
    }
    console.log(`Listo: http://${HOST}:${puerto}  (Ctrl+C para detenerlo)`);
});
