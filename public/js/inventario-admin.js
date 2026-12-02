/**
 * Actualiza cada 15 s el stock y las alertas de A02.
 * No cambia ningún formulario: stock_esperado está en A03, que no usa este archivo.
 */
(function () {
    'use strict';

    const raiz = document.querySelector('[data-estado-url]');

    if (!raiz || !window.sondear) {
        return;
    }

    function crear(nombre, texto, clase) {
        const elemento = document.createElement(nombre);
        elemento.textContent = texto;
        if (clase) {
            elemento.className = clase;
        }

        return elemento;
    }

    function actualizarFilas(productos) {
        productos.forEach((producto) => {
            const fila = raiz.querySelector('[data-fila-producto="' + Number(producto.id_producto) + '"]');
            if (!fila) {
                return;
            }

            fila.querySelector('[data-stock]').textContent = producto.stock;
            fila.querySelector('[data-minimo]').textContent = producto.stock_minimo;

            const estado = fila.querySelector('[data-estado]');
            estado.textContent = producto.etiqueta;
            estado.className = 'etiqueta ' + producto.clase;
        });
    }

    /** Debe quedar igual que admin/productos/_alertas.blade.php. */
    function actualizarAlertas(alertas) {
        const nuevas = document.createDocumentFragment();
        let idSede = null;
        let lista = null;

        alertas.forEach((alerta) => {
            if (alerta.id_sede !== idSede) {
                idSede = alerta.id_sede;
                lista = document.createElement('ul');
                nuevas.append(crear('h3', alerta.sede), lista);
            }

            const enlace = crear('a', alerta.nombre);
            enlace.href = alerta.url;

            const elemento = document.createElement('li');
            elemento.append(
                enlace,
                ' ',
                crear('span', alerta.etiqueta, 'etiqueta ' + alerta.clase),
                ' Stock: ' + alerta.stock + '. Mínimo: ' + alerta.stock_minimo + '.',
            );
            lista.append(elemento);
        });

        if (alertas.length === 0) {
            nuevas.append(crear('p', 'No hay alertas de stock.'));
        }

        const contenedor = raiz.querySelector('[data-alertas]');
        const firma = JSON.stringify(alertas);

        // Si no hay cambios, no se reemplaza la lista para no quitar el foco de un enlace.
        if (contenedor.dataset.firma !== firma) {
            contenedor.dataset.firma = firma;
            contenedor.replaceChildren(nuevas);
            raiz.querySelector('[data-total-alertas]').textContent = alertas.length;
        }
    }

    function iniciar() {
        return window.sondear({
            url: raiz.dataset.estadoUrl,
            intervalo: 15000,
            formato: 'json',
            alRecibir: (datos) => {
                actualizarFilas(datos.productos);
                actualizarAlertas(datos.alertas);
            },
        });
    }

    let sondeo = iniciar();

    // Al enviar un formulario se detiene, para que no compita por la sesión.
    document.addEventListener('submit', () => sondeo.detener());

    // Si se vuelve con el botón "Atrás", la página puede seguir con el sondeo detenido.
    window.addEventListener('pageshow', (evento) => {
        if (evento.persisted) {
            sondeo.detener();
            sondeo = iniciar();
        }
    });
})();
