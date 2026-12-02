// Muestra una barra mientras carga la página siguiente y evita enviar dos veces un formulario.
(() => {
    const barra = document.createElement('div');
    barra.className = 'barra-carga';
    barra.hidden = true;
    barra.setAttribute('role', 'status');
    const texto = document.createElement('span');
    texto.className = 'solo-lectores';
    barra.append(texto);
    document.body.prepend(barra);

    const mostrar = () => {
        barra.hidden = false;
        texto.textContent = 'Cargando…';
    };

    document.addEventListener('click', (evento) => {
        const enlace = evento.target.closest?.('a[href]');
        if (!enlace || evento.defaultPrevented || evento.button !== 0
            || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey
            || (enlace.target && enlace.target !== '_self') || enlace.hasAttribute('download')) {
            return;
        }
        const destino = new URL(enlace.href, location.href);
        const mismaPagina = destino.pathname === location.pathname && destino.search === location.search;
        // Las descargas no cambian de página: la barra se quedaría visible.
        if (destino.origin === location.origin && !mismaPagina && !/\/(pdf|excel)$/.test(destino.pathname)) {
            mostrar();
        }
    });

    document.addEventListener('submit', (evento) => {
        if (evento.defaultPrevented) {
            return;
        }
        const formulario = evento.target;
        if (formulario.dataset.enviando) {
            evento.preventDefault();
            return;
        }
        formulario.dataset.enviando = '1';
        mostrar();
        // Se espera a que el navegador reúna los datos: un botón desactivado no envía su valor.
        setTimeout(() => {
            formulario.querySelectorAll('button[type="submit"], button:not([type])').forEach((boton) => {
                if (!boton.disabled) {
                    boton.disabled = true;
                    boton.dataset.bloqueado = '1';
                }
            });
        });
    });

    // Al volver con "Atrás", el navegador puede mostrar la página tal como quedó.
    window.addEventListener('pageshow', () => {
        barra.hidden = true;
        texto.textContent = '';
        document.querySelectorAll('form[data-enviando]').forEach((formulario) => delete formulario.dataset.enviando);
        document.querySelectorAll('button[data-bloqueado]').forEach((boton) => {
            boton.disabled = false;
            delete boton.dataset.bloqueado;
        });
    });
})();
