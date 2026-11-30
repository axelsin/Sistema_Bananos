/**
 * Actualiza cada 10 s qué productos de la carta están agotados, sin recargar la página.
 * Solo es una ayuda visual: el servidor vuelve a comprobar el stock en cada acción.
 *
 *   <div data-disponibilidad-url="..." data-sedes-url="...">   data-sedes-url es opcional
 *     <article data-producto-id="5">
 *       <p data-agotado hidden>Agotado</p>                     si falta, se crea
 *       <a data-accion data-url="..." href="...">Elegir</a>    o un botón de enviar
 *
 * No usa window.sondear porque debe leer la respuesta 409 (sede inactiva).
 */
(function () {
    'use strict';

    const INTERVALO = 10000;
    const ESPERA_MAXIMA = 8000;
    const contenedor = document.querySelector('[data-disponibilidad-url]');

    if (!contenedor) {
        return;
    }

    let enCurso = false;
    let temporizador = null;
    let aviso = null;

    function cambiarAccion(accion, permitida) {
        if (accion instanceof HTMLButtonElement) {
            accion.disabled = !permitida;
            return;
        }

        if (!accion.dataset.url && accion.hasAttribute('href')) {
            accion.dataset.url = accion.getAttribute('href');
        }

        if (permitida && accion.dataset.url) {
            accion.setAttribute('href', accion.dataset.url);
            accion.removeAttribute('aria-disabled');
        } else {
            accion.removeAttribute('href');
            accion.setAttribute('aria-disabled', 'true');
        }
    }

    /** Con motivo null, el producto se puede pedir. */
    function actualizarTarjeta(tarjeta, motivo) {
        let etiqueta = tarjeta.querySelector('[data-agotado]');

        if (!etiqueta && motivo) {
            etiqueta = document.createElement('p');
            etiqueta.className = 'etiqueta etiqueta-peligro';
            etiqueta.dataset.agotado = '';
            tarjeta.prepend(etiqueta);
        }

        if (etiqueta) {
            etiqueta.hidden = motivo === null;
            if (motivo) {
                etiqueta.textContent = motivo;
            }
        }

        tarjeta.querySelectorAll('[data-accion], button[type="submit"]')
            .forEach((accion) => cambiarAccion(accion, motivo === null));
    }

    function mostrarSedeInactiva(inactiva) {
        if (!aviso) {
            if (!inactiva) {
                return;
            }

            aviso = document.createElement('p');
            aviso.className = 'alerta alerta-error';
            aviso.setAttribute('role', 'alert');
            aviso.textContent = 'Esta sede no está atendiendo. ';

            if (contenedor.dataset.sedesUrl) {
                const enlace = document.createElement('a');
                enlace.href = contenedor.dataset.sedesUrl;
                enlace.textContent = 'Elegir otra sede';
                aviso.append(enlace);
            } else {
                aviso.append('Elige otra sede.');
            }

            contenedor.prepend(aviso);
        }

        aviso.hidden = !inactiva;
    }

    function actualizar(datos) {
        const disponibles = new Map(datos.productos.map((producto) => [String(producto.id_producto), producto.disponible]));

        mostrarSedeInactiva(!datos.sede_activa);

        // El contenedor también puede ser la tarjeta, como en la página de un producto.
        const tarjetas = [...contenedor.querySelectorAll('[data-producto-id]')];
        if (contenedor.dataset.productoId) {
            tarjetas.push(contenedor);
        }

        tarjetas.forEach((tarjeta) => {
            const disponible = disponibles.get(tarjeta.dataset.productoId);

            if (disponible === undefined) {
                actualizarTarjeta(tarjeta, 'No disponible');
            } else {
                actualizarTarjeta(tarjeta, disponible ? null : 'Agotado');
            }
        });
    }

    async function consultar() {
        clearTimeout(temporizador);
        if (enCurso || document.hidden) {
            return;
        }

        enCurso = true;
        const control = new AbortController();
        const limite = setTimeout(() => control.abort(), ESPERA_MAXIMA);

        try {
            const respuesta = await fetch(contenedor.dataset.disponibilidadUrl, {
                headers: { 'Accept': 'application/json' },
                credentials: 'omit',
                cache: 'no-store',
                signal: control.signal,
            });

            if (respuesta.ok || respuesta.status === 409) {
                actualizar(await respuesta.json());
            }
        } catch (error) {
            // Se mantiene lo último que se mostró y se intenta otra vez.
            console.warn('No se pudo actualizar la disponibilidad.', error);
        } finally {
            clearTimeout(limite);
            enCurso = false;
            if (!document.hidden) {
                temporizador = setTimeout(consultar, INTERVALO);
            }
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearTimeout(temporizador);
        } else {
            consultar();
        }
    });

    consultar();
})();
