/** Contador de notificaciones y aviso de "pedido listo" (lo usa layouts/cliente). */
(function () {
    'use strict';

    const zona = document.getElementById('avisos-cliente');
    const contador = document.getElementById('contador-notificaciones');

    if (!zona || !window.sondear) {
        return;
    }

    const CLAVE = 'avisos-listo-mostrados';
    let mostrados = new Set();

    try {
        mostrados = new Set(JSON.parse(sessionStorage.getItem(CLAVE)) || []);
    } catch (error) {
        // Sin sessionStorage, el aviso se muestra una vez por página.
    }

    function recordar(id) {
        mostrados.add(id);
        try {
            sessionStorage.setItem(CLAVE, JSON.stringify([...mostrados]));
        } catch (error) {
            // Ver el comentario anterior.
        }
    }

    function mostrarAviso(item) {
        const aviso = document.createElement('div');
        aviso.className = 'alerta alerta-exito aviso-flotante';

        const texto = document.createElement('p');
        texto.textContent = item.mensaje;

        const acciones = document.createElement('div');
        acciones.className = 'acciones';

        if (zona.dataset.urlNotificaciones) {
            const enlace = document.createElement('a');
            enlace.href = zona.dataset.urlNotificaciones;
            enlace.textContent = 'Ver notificaciones';
            acciones.append(enlace);
        }

        const cerrar = document.createElement('button');
        cerrar.type = 'button';
        cerrar.className = 'boton boton-secundario';
        cerrar.textContent = 'Cerrar';
        cerrar.addEventListener('click', () => aviso.remove());
        acciones.append(cerrar);

        aviso.append(texto, acciones);
        zona.append(aviso);
    }

    window.sondear({
        url: zona.dataset.url,
        intervalo: 15000,
        alRecibir(datos) {
            if (contador) {
                const noLeidas = Number(datos.no_leidas) || 0;
                contador.hidden = noLeidas === 0;
                contador.textContent = noLeidas + ' sin leer';
            }

            for (const item of datos.items || []) {
                if (item.estado === 'listo' && !mostrados.has(item.id)) {
                    recordar(item.id);
                    mostrarAviso(item);
                }
            }
        },
    });
})();
