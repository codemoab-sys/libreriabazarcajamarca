(function () {
    /*=============================================
    TAMAÑO DE LETRA (global: todos los módulos)
    Se guarda por usuario en localStorage.
    =============================================*/
    var CLAVE_LETRA = 'libreria-letra-' + (window.ID_USUARIO || 0);

    function aplicarLetra(grande) {
        grande = !!grande;
        var contenedores = document.querySelectorAll('.content-wrapper');
        for (var i = 0; i < contenedores.length; i++) {
            contenedores[i].classList.toggle('letra-grande', grande);
        }

        var estado = document.getElementById('estadoLetraActual');
        if (estado) {
            estado.textContent = grande ? 'Actual: letra agrandada (+2px)' : 'Actual: tamaño normal';
        }
        var btnNormal = document.getElementById('btnLetraNormal');
        var btnGrande = document.getElementById('btnLetraGrandeGlobal');
        if (btnNormal) btnNormal.classList.toggle('active', !grande);
        if (btnGrande) btnGrande.classList.toggle('active', grande);

        try {
            if (grande) localStorage.setItem(CLAVE_LETRA, '1');
            else localStorage.removeItem(CLAVE_LETRA);
        } catch (error) {
            console.error('No se pudo guardar el tamaño de letra.', error);
        }
    }

    var letraGrande = false;
    try {
        letraGrande = localStorage.getItem(CLAVE_LETRA) === '1';
    } catch (error) { /* almacenamiento no disponible */ }
    aplicarLetra(letraGrande);

    var botonLetra = document.getElementById('btnConfigLetra');
    if (botonLetra) {
        botonLetra.addEventListener('click', function (evento) {
            evento.preventDefault();
            if (window.jQuery && jQuery.fn.modal) {
                jQuery('#modalTamanoLetra').modal('show');
            }
        });
    }

    var btnNormal = document.getElementById('btnLetraNormal');
    var btnGrande = document.getElementById('btnLetraGrandeGlobal');
    if (btnNormal) {
        btnNormal.addEventListener('click', function () { aplicarLetra(false); });
    }
    if (btnGrande) {
        btnGrande.addEventListener('click', function () { aplicarLetra(true); });
    }

    /*=============================================
    MODO OSCURO
    =============================================*/
    var boton = document.getElementById('cambiarTema');

    if (!boton) {
        return;
    }

    function actualizarBoton(tema) {
        var modoOscuro = tema === 'dark';
        var icono = boton.querySelector('i');
        var texto = boton.querySelector('span');

        boton.setAttribute('aria-label', modoOscuro ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
        boton.setAttribute('title', modoOscuro ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');
        icono.className = modoOscuro ? 'fa fa-sun-o' : 'fa fa-moon-o';

        if (texto) {
            texto.textContent = modoOscuro ? ' Modo claro' : ' Modo oscuro';
        }
    }

    actualizarBoton(document.documentElement.getAttribute('data-theme'));

    boton.addEventListener('click', function (evento) {
        evento.preventDefault();

        var temaActual = document.documentElement.getAttribute('data-theme');
        var nuevoTema = temaActual === 'dark' ? 'light' : 'dark';

        document.documentElement.setAttribute('data-theme', nuevoTema);
        actualizarBoton(nuevoTema);

        try {
            localStorage.setItem('libreria-theme', nuevoTema);
        } catch (error) {
            console.error('No se pudo guardar la preferencia del tema.', error);
        }
    });
})();
