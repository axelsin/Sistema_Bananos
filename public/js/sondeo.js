/**
 * Consulta una URL cada cierto tiempo.
 *
 *   window.sondear({ url, intervalo: 5000, formato: 'json', alRecibir: (datos) => {} });
 *
 * - La primera consulta se hace de inmediato. La siguiente espera a que termine la anterior.
 * - Se pausa si la pestaña está oculta y consulta otra vez al volver a ella.
 * - Si la sesión terminó o cambió el permiso (401, 403, 419), recarga la página.
 * - Con formato 'html', alRecibir recibe un texto ya generado por Blade. Los valores
 *   de un JSON se muestran con textContent, nunca con innerHTML.
 *
 * Devuelve { consultar, detener }.
 */
(function () {
    'use strict';

    const SIN_ACCESO = [401, 403, 419];
    const ESPERA_MAXIMA = 15000;
    const PAUSA_ENTRE_RECARGAS = 30000;

    /** Evita recargar sin fin si la página abre bien, pero la consulta no tiene permiso. */
    function recargar(url) {
        const clave = 'sondeo-recarga:' + url;

        try {
            const ultima = Number(sessionStorage.getItem(clave));
            if (Date.now() - ultima < PAUSA_ENTRE_RECARGAS) {
                return;
            }
            sessionStorage.setItem(clave, String(Date.now()));
        } catch (error) {
            return; // Sin sessionStorage no se puede saber si ya se recargó.
        }

        window.location.reload();
    }

    window.sondear = function ({ url, intervalo = 5000, alRecibir, formato = 'json' }) {
        let enCurso = false;
        let detenido = false;
        let temporizador = null;

        function programar() {
            clearTimeout(temporizador);
            if (!detenido && !document.hidden) {
                temporizador = setTimeout(consultar, intervalo);
            }
        }

        function detener() {
            detenido = true;
            clearTimeout(temporizador);
            document.removeEventListener('visibilitychange', alCambiarVisibilidad);
        }

        async function consultar() {
            if (enCurso || detenido || document.hidden) {
                return;
            }

            enCurso = true;
            clearTimeout(temporizador);
            const control = new AbortController();
            const limite = setTimeout(() => control.abort(), ESPERA_MAXIMA);

            try {
                const respuesta = await fetch(url, {
                    headers: {
                        // Con */*, Laravel responde 401 en vez de enviar la página de login.
                        'Accept': formato === 'json' ? 'application/json' : '*/*',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: control.signal,
                });

                if (SIN_ACCESO.includes(respuesta.status) || respuesta.redirected) {
                    detener();
                    recargar(url);
                } else if (respuesta.ok) {
                    const datos = formato === 'json' ? await respuesta.json() : await respuesta.text();
                    if (!detenido) {
                        alRecibir(datos);
                    }
                }
            } catch (error) {
                // Una falla de red no detiene las consultas: se intenta otra vez.
                console.warn('No se pudo actualizar la información.', error);
            } finally {
                clearTimeout(limite);
                enCurso = false;
                programar();
            }
        }

        function alCambiarVisibilidad() {
            if (document.hidden) {
                clearTimeout(temporizador);
            } else {
                consultar();
            }
        }

        document.addEventListener('visibilitychange', alCambiarVisibilidad);
        consultar();

        return { consultar, detener };
    };
})();
