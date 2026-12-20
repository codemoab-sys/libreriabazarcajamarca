/*=============================================
MODULO: PUNTO DE VENTA (POS)
=============================================*/
(function () {
  'use strict';

  var $carrito = $('#carritoPOS');
  if (!$carrito.length) return;

  var puedeVender = window.POS_PUEDE_VENDER === true;
  var puedeAnular = window.POS_PUEDE_ANULAR === true;
  var cajaAbierta = window.POS_CAJA_ABIERTA === true;

  var metodos = [];
  var carrito = [];
  var pagos = [];
  var totalVenta = 0;
  var pagosEditados = false;

  var historial = { pagina: 1, porPagina: 15, busqueda: '', estado: '', fecha_desde: '', fecha_hasta: '' };
  var historialCargado = false;

  /*---------- UTILIDADES ----------*/

  function escapar(t) {
    return String(t === null || t === undefined ? '' : t)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function soles(v) { return 'S/ ' + Number(v || 0).toFixed(2); }

  function num(v, dec) { return Number(v || 0).toFixed(dec === undefined ? 2 : dec); }

  function respuesta(xhr) {
    var r = (xhr && xhr.responseJSON) || {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function imagenProducto(p) {
    if (p.imagen_mini) return p.imagen_mini;

    var nombre = String(p.nombre || '').toLowerCase();
    var categoria = String(p.categoria || '').toUpperCase();
    var iconos = [
      [/pan|bizcocho|queque|galleta|tostada|tortilla|rosquita/, '🥖'],
      [/jamon|hot dog|salchicha|chorizo|mortadela|tocino|hamburguesa/, '🥩'],
      [/helado/, '🍦'],
      [/nugget|pollo/, '🍗'],
      [/papa/, '🍟'],
      [/verdura/, '🥦'],
      [/choclo|maiz/, '🌽'],
      [/fresa/, '🍓'],
      [/pescado/, '🐟'],
      [/tequeño|queso/, '🧀'],
      [/perro|canino|hueso/, '🐶'],
      [/gato|gatito|arena/, '🐱'],
      [/shampoo/, '🧴'],
      [/cuaderno|libro/, '📓'],
      [/lapiz|lapicero|plumon/, '✏️'],
      [/borrador|tajador|pegamento|colores/, '✂️']
    ];
    var icono = '';

    for (var i = 0; i < iconos.length; i++) {
      if (iconos[i][0].test(nombre)) {
        icono = iconos[i][1];
        break;
      }
    }

    if (!icono) {
      if (categoria.indexOf('BEBIDA') !== -1) icono = '🥤';
      else if (categoria.indexOf('LACTEO') !== -1) icono = '🥛';
      else if (categoria.indexOf('FRUTA') !== -1) icono = '🍎';
      else if (categoria.indexOf('HIGIENE') !== -1) icono = '🧴';
      else if (categoria.indexOf('SNACK') !== -1) icono = '🍿';
      else if (categoria.indexOf('CONGELADO') !== -1) icono = '🧊';
      else if (categoria.indexOf('MASCOTA') !== -1) icono = '🐾';
      else if (categoria.indexOf('PANADER') !== -1) icono = '🥖';
      else if (categoria.indexOf('CARNES') !== -1) icono = '🥩';
      else if (categoria.indexOf('UTILES') !== -1) icono = '📚';
      else icono = '🛒';
    }

    var color = ['#dcfce7', '#dbeafe', '#fef3c7', '#fce7f3', '#ede9fe'];
    var suma = String(p.codigo || p.nombre || '').split('').reduce(function (total, letra) {
      return total + letra.charCodeAt(0);
    }, 0);
    var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1080" height="1080" viewBox="0 0 1080 1080">' +
      '<rect width="1080" height="1080" rx="120" fill="' + color[suma % color.length] + '"/>' +
      '<circle cx="540" cy="540" r="360" fill="#ffffff" fill-opacity=".72"/>' +
      '<text x="540" y="665" text-anchor="middle" font-size="430">' + icono + '</text></svg>';

    return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg);
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/pos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function mostrarImagenProducto(src, nombre) {
    $('#modalImagenPOSLabel').text(nombre || 'Producto');
    $('#imagenAmpliadaPOS').attr('src', src).attr('alt', nombre || 'Producto');
    $('#modalImagenPOS').modal('show');
  }

  function limpiarErrores() {
    $('#tabVenta, #modalPagoPOS').find('.help-block[data-error]').text('');
    $('#formAnularVenta').find('.help-block[data-error]').text('');
  }

  function pintarErrores(errores) {
    if (!errores) return;
    $.each(errores, function (campo, mensaje) {
      if (Array.isArray(mensaje)) mensaje = mensaje.join(' ');
      var clave = campo;
      if (campo.indexOf('detalle_') === 0) clave = 'detalle';
      $('#tabVenta, #modalPagoPOS').find('.help-block[data-error="' + clave + '"]').text(mensaje);
      $('#formAnularVenta').find('.help-block[data-error="' + clave + '"]').text(mensaje);
    });
  }

  /*---------- BUSQUEDA DE PRODUCTOS ----------*/

  var xhrBusqueda = null;
  var temporizadorBusqueda = null;
  var catalogoProductos = {};

  /* Estado del buscador: habilitado solo con caja abierta y permiso de venta;
     si no, placeholder/title dejan claro por que no se puede escanear */
  function actualizarBuscador() {
    var $buscar = $('#buscarProductoPOS');
    if (!$buscar.length) return;
    var habilitado = cajaAbierta && puedeVender;
    $buscar.prop('disabled', !habilitado);
    if (habilitado) {
      $buscar.attr('placeholder', 'Escanear código de barras o escribir el nombre...').removeAttr('title');
    } else if (!cajaAbierta) {
      $buscar.attr('placeholder', 'Abre la caja para escanear productos')
        .attr('title', 'Abre la caja para poder escanear productos');
    } else {
      $buscar.attr('placeholder', 'Tu perfil no permite registrar ventas')
        .attr('title', 'Tu perfil no permite registrar ventas');
    }
  }

  /* Coincidencia exacta por codigo de barras (y opcionalmente por codigo interno) */
  function buscarExacto(productos, texto, soloBarras) {
    texto = String(texto === null || texto === undefined ? '' : texto).trim();
    if (!texto) return null;
    for (var i = 0; i < productos.length; i++) {
      var p = productos[i];
      if (String(p.codigo_barras || '').trim() === texto) return p;
      if (!soloBarras && String(p.codigo || '').trim() === texto) return p;
    }
    return null;
  }

  /* opciones.autoAgregar: 'enter' (Enter: exacto o unico resultado)
                           'exacto' (busqueda en vivo: solo coincidencia exacta
                                     de codigo de barras, para pistolas sin Enter) */
  function buscarProductos(opciones) {
    opciones = opciones || {};
    var textoCrudo = String($('#buscarProductoPOS').val() || '');
    var texto = textoCrudo.trim();
    clearTimeout(temporizadorBusqueda);
    if (xhrBusqueda) xhrBusqueda.abort();

    var xhr = xhrBusqueda = post({ accion: 'buscarProducto', busqueda: texto, limite: 100 });
    xhr
      .done(function (r) {
        var $box = $('#resultadosPOS').empty();
        var productos = (r && r.ok && r.productos) || [];

        if (!productos.length) {
          $box.append('<div class="col-md-12"><p class="text-muted">Sin coincidencias.</p></div>');
          return;
        }

        for (var i = 0; i < productos.length; i++) {
          var p = productos[i];
          catalogoProductos[p.id] = p;
          var sinStock = Number(p.stock) <= 0;
          var miniatura = imagenProducto(p);
          var imagenCompleta = p.imagen_full || miniatura;
          var img = '<button type="button" class="pos-product-zoom" data-imagen="' +
            escapar(imagenCompleta) + '" data-nombre="' + escapar(p.nombre) +
            '" aria-label="Ampliar imagen de ' + escapar(p.nombre) + '" title="Ampliar imagen">' +
            '<img class="pos-product-image" src="' + escapar(miniatura) +
            '" alt="' + escapar(p.nombre) + '" loading="lazy">' +
            '<span class="pos-product-zoom-icon"><i class="fa fa-search-plus"></i></span>' +
            '</button>';

          $box.append(
            '<div class="col-md-3 col-sm-4 col-xs-6" style="margin-bottom:10px">' +
              '<div class="box box-solid ' + (sinStock ? 'box-default' : 'box-primary') + '" style="margin-bottom:0">' +
                '<div class="box-body text-center" style="padding:8px">' +
                  '<div class="pos-product-image-wrap">' + img + '</div>' +
                  '<strong style="font-size:12px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" ' +
                    'title="' + escapar(p.nombre) + '">' + escapar(p.nombre) + '</strong>' +
                  '<div class="pos-product-info">' +
                    '<span class="text-green text-bold">' + soles(p.precio_venta) + '</span>' +
                    ((p.presentaciones || []).length
                      ? '<br><button type="button" class="btn btn-xs btn-default btnVerPresentacionesPOS" ' +
                        'data-id="' + p.id + '" style="margin-top:3px" ' +
                        'title="Ver presentaciones de este producto">' +
                        '<i class="fa fa-cubes"></i> ' + p.presentaciones.length +
                        ' presentacion' + (p.presentaciones.length > 1 ? 'es' : '') + '</button>'
                      : (window.POS_PUEDE_CREAR_PRODUCTO === true
                        ? '<br><button type="button" class="btn btn-xs btn-default btnAgregarPresentacionPOS" ' +
                          'data-id="' + p.id + '" style="margin-top:3px" ' +
                          'title="Agregar presentacion a este producto">' +
                          '<i class="fa fa-plus"></i> Presentacion</button>'
                        : '')) +
                    '<small class="' + (sinStock ? 'text-red' : 'text-muted') + '">' +
                      (Number(p.stock) < 0
                        ? 'Debe ' + num(Math.abs(Number(p.stock)), 0) + ' unid.'
                        : sinStock ? 'Sin stock' : 'Stock ' + num(p.stock, 0)) + '</small>' +
                  '</div>' +
                  '<button type="button" class="btn btn-sm btn-success btn-block btnAgregarPOS" data-id="' + p.id + '" data-codigo="' +
                    escapar(p.codigo) + '" style="margin-top:4px">' +
                    '<i class="fa fa-cart-plus"></i> Agregar</button>' +
                '</div>' +
              '</div>' +
            '</div>');
        }

        /* Auto-agregado: sin setTimeout, con la respuesta en la mano */
        if (!opciones.autoAgregar) return;
        if (String($('#buscarProductoPOS').val() || '') !== textoCrudo) return;

        var elegido = buscarExacto(productos, texto, opciones.autoAgregar !== 'enter');
        if (!elegido && opciones.autoAgregar === 'enter' && productos.length === 1) {
          elegido = productos[0];
        }
        if (!elegido) return;

        agregarAlCarrito(elegido);
        $('#buscarProductoPOS').val('').focus();
      })
      .fail(function (jqXHR, estado) { if (estado !== 'abort') $('#resultadosPOS').empty(); });
  }

  $(document).on('click', '.pos-product-zoom', function () {
    mostrarImagenProducto($(this).attr('data-imagen'), $(this).attr('data-nombre'));
  });

  /* Ver Y seleccionar presentaciones desde la tarjeta: abre el mismo
     selector que el boton Agregar (se puede cancelar sin agregar nada) */
  $(document).on('click', '.btnVerPresentacionesPOS', function (e) {
    e.stopPropagation();
    var id = parseInt($(this).data('id'), 10);
    var p = catalogoProductos[id];
    if (!p) return;
    productoPendientePresentacion = p;
    abrirSelectorPresentacion(p);
  });

  $(document).on('click', '.btnVerImagenCarrito', function () {
    var indice = parseInt($(this).data('fila'), 10);
    if (isNaN(indice) || !carrito[indice]) return;
    mostrarImagenProducto(carrito[indice].imagen, carrito[indice].nombre);
  });

  /* ---------- CARRITO / PRESENTACIONES ---------- */

  var productoPendientePresentacion = null;

  function agregarAlCarrito(p) {
    var presentaciones = p.presentaciones || [];
    if (presentaciones.length > 0) {
      /* El producto tiene presentaciones: elegir una antes de agregar */
      productoPendientePresentacion = p;
      abrirSelectorPresentacion(p);
      return;
    }
    insertarEnCarrito(p, null);
  }

  function abrirSelectorPresentacion(p) {
    var $box = $('#opcionesPresentacionPOS').empty();
    $('#tituloPresentacionPOS').text(p.nombre || 'Elegir presentación');

    /* Alta rapida de presentaciones: solo perfiles que pueden crear productos */
    $('#btnNuevaPresentacionPOS').toggle(window.POS_PUEDE_CREAR_PRODUCTO === true);

    /* Opcion base: unidad del producto (precio del catalogo) */
    var opciones = [{
      id: 0,
      nombre: 'UNIDAD',
      factor: 1,
      precio: Number(p.precio_venta)
    }];
    var presentaciones = p.presentaciones || [];
    for (var i = 0; i < presentaciones.length; i++) {
      var pres = presentaciones[i];
      opciones.push({
        id: Number(pres.id),
        nombre: String(pres.nombre || '').toUpperCase(),
        factor: Number(pres.factor) || 1,
        precio: Number(pres.precio_venta)
      });
    }

    for (var j = 0; j < opciones.length; j++) {
      var op = opciones[j];
      var detalle = op.factor > 1
        ? num(op.factor, 0) + ' unid. base'
        : 'unidad base';
      $box.append(
        '<button type="button" class="btn btn-default btn-block text-left btnElegirPresentacion" ' +
          'style="margin-bottom:6px" data-indice="' + j + '">' +
          '<strong>' + escapar(op.nombre) + '</strong>' +
          '<span class="pull-right text-green text-bold">' + soles(op.precio) + '</span>' +
          '<br><small class="text-muted">' + detalle + '</small>' +
        '</button>');
    }

    $box.data('opciones', opciones);
    $('#modalPresentacionPOS').modal('show');
  }

  $(document).on('click', '.btnElegirPresentacion', function () {
    var indice = parseInt($(this).data('indice'), 10);
    var $box = $('#opcionesPresentacionPOS');
    var opciones = $box.data('opciones') || [];
    var p = productoPendientePresentacion;
    if (!p || isNaN(indice) || !opciones[indice]) return;

    $('#modalPresentacionPOS').modal('hide');
    productoPendientePresentacion = null;
    insertarEnCarrito(p, opciones[indice]);
  });

  $('#modalPresentacionPOS').on('hidden.bs.modal', function () {
    productoPendientePresentacion = null;
  });

  /* ---------- NUEVA PRESENTACION DESDE EL SELECTOR O LA TARJETA ---------- */

  function abrirModalNuevaPresentacion(p) {
    productoPendientePresentacion = p;
    $('#npNombreProducto').text(p.nombre || '');
    $('#npNombre, #npPrecio').val('');
    $('#npFactor').val('1');
    $('#npUnidad').val(p.unidad_medida || 'NIU');
    $('#npError').text('');
    $('#modalNuevaPresentacionPOS').modal('show');
  }

  $(document).on('click', '#btnNuevaPresentacionPOS', function () {
    var p = productoPendientePresentacion;
    if (!p) return;
    abrirModalNuevaPresentacion(p);
  });

  /* Boton "+" de la tarjeta: producto SIN presentaciones */
  $(document).on('click', '.btnAgregarPresentacionPOS', function (e) {
    e.stopPropagation();
    var id = parseInt($(this).data('id'), 10);
    var p = catalogoProductos[id];
    if (!p) return;
    abrirModalNuevaPresentacion(p);
  });

  $('#modalNuevaPresentacionPOS').on('shown.bs.modal', function () {
    $('#npNombre').trigger('focus');
  });

  /* Enter en los campos -> guardar (Enter en nombre pasa a factor) */
  $('#npNombre').on('keydown', function (e) {
    if (e.which === 13 || e.key === 'Enter') {
      e.preventDefault();
      $('#npFactor').trigger('focus').select();
    }
  });
  $('#npFactor, #npPrecio').on('keydown', function (e) {
    if (e.which === 13 || e.key === 'Enter') {
      e.preventDefault();
      $('#btnGuardarNuevaPresentacionPOS').trigger('click');
    }
  });

  $('#btnGuardarNuevaPresentacionPOS').on('click', function () {
    var p = productoPendientePresentacion;
    if (!p) return;

    var $btn = $(this);
    var nombre = $.trim($('#npNombre').val() || '').toUpperCase();
    var factor = parseFloat($('#npFactor').val());
    var precio = parseFloat($('#npPrecio').val());
    var unidad = $('#npUnidad').val() || 'NIU';

    if (nombre.length < 1) {
      $('#npError').text('Indica el nombre de la presentacion.');
      $('#npNombre').trigger('focus');
      return;
    }
    if (!isFinite(factor) || factor <= 0) {
      $('#npError').text('Las unidades base deben ser mayores a cero.');
      $('#npFactor').trigger('focus');
      return;
    }
    if (!isFinite(precio) || precio < 0) {
      $('#npError').text('Indica un precio valido.');
      $('#npPrecio').trigger('focus');
      return;
    }

    $btn.prop('disabled', true);

    post({
      accion: 'agregarPresentacion',
      id: p.id,
      nombre: nombre,
      factor: factor,
      unidad_medida: unidad,
      precio_venta: precio
    }).done(function (r) {
      if (!r || !r.ok || !r.presentacion) {
        $('#npError').text((r && r.msg) || 'No se pudo guardar la presentacion.');
        return;
      }

      /* Actualiza el producto en cache y vuelve a pintar el selector */
      p.presentaciones = p.presentaciones || [];
      p.presentaciones.push(r.presentacion);
      var enCache = catalogoProductos[p.id];
      if (enCache && enCache !== p) {
        enCache.presentaciones = p.presentaciones;
      }

      $('#modalNuevaPresentacionPOS').modal('hide');
      abrirSelectorPresentacion(p);
      buscarProductos();
      alertaExito(r.msg || 'Presentacion agregada.', 1200);
    }).fail(function (xhr) {
      var data = (xhr && xhr.responseJSON) || {};
      $('#npError').text(data.msg || 'Error de conexion con el servidor.');
    }).always(function () {
      $btn.prop('disabled', false);
    });
  });

  function insertarEnCarrito(p, opcion) {
    var idPresentacion = opcion && opcion.id > 0 ? opcion.id : null;
    var nombrePresentacion = opcion && opcion.id > 0 ? opcion.nombre : '';
    var factor = opcion && opcion.id > 0 ? (Number(opcion.factor) || 1) : 1;
    var precio = opcion ? Number(opcion.precio) : Number(p.precio_venta);

    for (var i = 0; i < carrito.length; i++) {
      var existenteId = carrito[i].id_presentacion || 0;
      if (String(carrito[i].id) === String(p.id) && String(existenteId) === String(idPresentacion || 0)) {
        carrito[i].cantidad = Math.round((carrito[i].cantidad + 1) * 1000) / 1000;
        pintarCarrito();
        return;
      }
    }

    carrito.push({
      id: p.id,
      codigo: p.codigo,
      nombre: p.nombre,
      imagen: p.imagen_full || imagenProducto(p),
      precio: precio,
      stock: Number(p.stock),
      cantidad: 1,
      descuento: 0,
      id_presentacion: idPresentacion,
      presentacion: nombrePresentacion,
      factor: factor
    });
    pintarCarrito();

    if (Number(p.stock) <= 0) {
      alerta('Sin stock: ' + p.nombre, 'warning', 1600);
    }
  }

  $(document).on('click', '.btnAgregarPOS', function () {
    if ($(this).hasClass('disabled')) return;
    var id = parseInt($(this).data('id'), 10);
    var codigo = $(this).attr('data-codigo');

    var enCache = catalogoProductos[id];
    if (enCache) {
      agregarAlCarrito(enCache);
      return;
    }

    post({ accion: 'buscarProducto', busqueda: codigo, limite: 12 })
      .done(function (r) {
        var productos = (r && r.ok && r.productos) || [];
        for (var i = 0; i < productos.length; i++) {
          if (parseInt(productos[i].id, 10) === id) { agregarAlCarrito(productos[i]); break; }
        }
      });
  });

  $('#btnBuscarPOS').on('click', function () { buscarProductos(); });

  /* Busqueda en vivo: espera 300 ms tras la ultima tecla.
     autoAgregar 'exacto' = si el texto coincide exactamente con un codigo
     de barras se agrega solo (pistolas que no envian Enter). */
  $('#buscarProductoPOS').on('input', function () {
    clearTimeout(temporizadorBusqueda);
    temporizadorBusqueda = setTimeout(function () { buscarProductos({ autoAgregar: 'exacto' }); }, 300);
  });

  $('#buscarProductoPOS').on('keydown', function (e) {
    if (e.which === 13 || e.key === 'Enter') {
      e.preventDefault();
      buscarProductos({ autoAgregar: 'enter' });
    }
  });

  /* Captura global de la pistola: si el foco no esta en un campo de texto
     (y no hay modal/dialogo abierto), las teclas van al buscador de productos */
  $(document).on('keydown', function (e) {
    if (e.ctrlKey || e.altKey || e.metaKey || e.isComposing) return;
    if (!e.key || e.key.length !== 1 || e.key === ' ') return;

    var $buscar = $('#buscarProductoPOS');
    if (!$buscar.length || $buscar.prop('disabled') || !$buscar.is(':visible')) return;
    if ($('.modal.in').length || $('.swal2-container:visible').length) return;

    var $target = $(e.target);
    if ($target.is('input, textarea, select') || $target.is('[contenteditable="true"]')) return;
    if ($target.closest('.select2-container, .select2-dropdown').length) return;

    e.preventDefault();
    $buscar.focus();
    $buscar.val(String($buscar.val() || '') + e.key).trigger('input');
  });

  $('#btnVaciarCarrito').on('click', function () {
    if (!carrito.length) return;
    alertaConfirmar('Vaciar carrito', 'Se quitaran todos los productos.', 'Si, vaciar')
      .then(function (r) {
        if (!r || !r.isConfirmed) return;
        carrito = [];
        pintarCarrito();
      });
  });

  /*---------- CARRITO ----------*/

  /* Factor con IGV configurado en el sistema (vistas/plantilla.php). */
  function factorIgv() {
    return (typeof window.IGV_FACTOR === 'number' && window.IGV_FACTOR > 0)
      ? window.IGV_FACTOR : 1.18;
  }

  /* Mismo desglose que el servidor (modelo/util.php :: desglosarLinea):
     subtotal = valor_unitario * cantidad - descuento, todo sin IGV. */
  function lineaCalculos(l) {
    var factor = factorIgv();
    var bruto = Math.round(l.cantidad * l.precio * 100) / 100;
    var descuento = Math.min(l.descuento || 0, bruto);
    var total = Math.round((bruto - descuento) * 100) / 100;
    var valorUnitario = Math.round((l.precio / factor) * 10000) / 10000;
    var descuentoBase = Math.round((descuento / factor) * 100) / 100;
    var subtotal = Math.round((valorUnitario * l.cantidad - descuentoBase) * 100) / 100;
    var igv = Math.round((total - subtotal) * 100) / 100;
    return { total: total, subtotal: subtotal, igv: igv };
  }

  function lineaImporte(l) {
    return lineaCalculos(l).total;
  }

  function calcularTotales() {
    var subtotal = 0;
    var igv = 0;
    var total = 0;
    for (var i = 0; i < carrito.length; i++) {
      var c = lineaCalculos(carrito[i]);
      subtotal = Math.round((subtotal + c.subtotal) * 100) / 100;
      igv = Math.round((igv + c.igv) * 100) / 100;
      total = Math.round((total + c.total) * 100) / 100;
    }

    totalVenta = total;
    return { subtotal: subtotal, igv: igv, total: total };
  }

  /*---------- BORRADOR LOCAL (no pierde el carrito al refrescar) ----------
     Se guarda en localStorage por usuario: si la pagina se actualiza o el
     navegador se cierra, carrito, pagos, cliente, comprobante y observacion
     se recuperan solos. Se borra al confirmar la venta. */
  var CLAVE_BORRADOR = 'pos_borrador_' + (window.ID_USUARIO || 0);
  var clientePendienteBorrador = '';

  function leerBorradorPOS() {
    try {
      var bruto = localStorage.getItem(CLAVE_BORRADOR);
      return bruto ? JSON.parse(bruto) : null;
    } catch (e) {
      return null;
    }
  }

  function guardarBorradorPOS() {
    var pagosVacios = true;
    for (var i = 0; i < pagos.length; i++) {
      if (Number(pagos[i].monto) > 0) { pagosVacios = false; break; }
    }

    var datos = {
      carrito: carrito,
      pagos: pagos,
      pagosEditados: pagosEditados,
      id_cliente: $('#clientePOS').val() || '',
      comprobante: $('#comprobantePOS').val() || '',
      observacion: $('#observacionPOS').val() || '',
      guardado: Date.now()
    };

    var vacio = !carrito.length && pagosVacios && !datos.observacion;
    try {
      if (vacio) localStorage.removeItem(CLAVE_BORRADOR);
      else localStorage.setItem(CLAVE_BORRADOR, JSON.stringify(datos));
    } catch (e) { /* almacenamiento no disponible */ }
  }

  function descartarBorradorPOS() {
    try { localStorage.removeItem(CLAVE_BORRADOR); } catch (e) { /* sin soporte */ }
  }

  function restaurarBorradorPOS() {
    var b = leerBorradorPOS();
    if (!b || !Array.isArray(b.carrito) || !b.carrito.length) return;

    /* Expira a las 24 h: no recuperar carritos viejos */
    if (b.guardado && (Date.now() - Number(b.guardado)) > 24 * 60 * 60 * 1000) {
      descartarBorradorPOS();
      return;
    }

    carrito = b.carrito;
    if (Array.isArray(b.pagos) && b.pagos.length) {
      pagos = b.pagos;
      pagosEditados = !!b.pagosEditados;
    }
    if (b.observacion) $('#observacionPOS').val(b.observacion);
    if (b.comprobante) setComprobante(b.comprobante);
    if (b.id_cliente) clientePendienteBorrador = String(b.id_cliente);
  }

  function pintarCarrito() {
    if (!carrito.length) {
      $carrito.html('<tr><td colspan="6" class="text-center text-muted" style="padding:24px">' +
        'Carrito vacío. Busca un producto para empezar.</td></tr>');
      $('#btnAbrirPagoPOS').prop('disabled', true);
      recalcular();
      return;
    }

    var html = '';
    for (var i = 0; i < carrito.length; i++) {
      var l = carrito[i];
      var etiquetaPresentacion = l.presentacion
        ? '<br><span class="label label-info">' + escapar(l.presentacion) +
          (l.factor > 1 ? ' · ' + num(l.factor, 0) + ' unid.' : '') + '</span>'
        : '';
      html += '<tr>' +
        '<td><strong>' + escapar(l.nombre) + '</strong>' + etiquetaPresentacion + '<br>' +
          '<small class="text-muted">' + escapar(l.codigo) + ' · stock ' + num(l.stock, 0) + '</small></td>' +
        '<td><input type="number" class="form-control input-sm text-right" min="0.01" max="999999" step="0.01" ' +
          'data-fila="' + i + '" data-campo="precio" value="' + num(l.precio, 2) + '" ' +
          (window.POS_PUEDE_EDITAR_PRECIO
            ? 'aria-label="Precio de ' + escapar(l.nombre) + '"'
            : 'readonly tabindex="-1" title="Precio fijo del catálogo (no editable)" aria-label="Precio de ' + escapar(l.nombre) + '"') +
          '></td>' +
        '<td><input type="number" class="form-control input-sm text-center" min="0.1" step="0.1" ' +
          'max="999999" data-fila="' + i + '" data-campo="cantidad" value="' + num(l.cantidad, 1) + '"></td>' +
        '<td><input type="number" class="form-control input-sm text-right" min="0" step="0.01" ' +
          'data-fila="' + i + '" data-campo="descuento" value="' + num(l.descuento, 2) + '"></td>' +
        '<td class="text-right text-bold">' + soles(lineaImporte(l)) + '</td>' +
        '<td class="text-center text-nowrap">' +
          '<button type="button" class="btn btn-xs btn-default btnVerImagenCarrito" ' +
            'data-fila="' + i + '" title="Ver imagen de ' + escapar(l.nombre) + '" ' +
            'aria-label="Ver imagen de ' + escapar(l.nombre) + '">' +
            '<i class="fa fa-eye"></i></button> ' +
          '<button type="button" class="btn btn-xs btn-danger btnQuitarPOS" ' +
            'data-fila="' + i + '" title="Quitar producto" aria-label="Quitar producto">' +
            '<i class="fa fa-times"></i></button></td>' +
        '</tr>';
    }
    $carrito.html(html);
    $('#btnAbrirPagoPOS').prop('disabled', !cajaAbierta || !puedeVender);
    recalcular();
  }

  $('#btnAbrirPagoPOS').on('click', function () {
    if (!carrito.length || !cajaAbierta || !puedeVender) return;
    limpiarErrores();
    pintarPagos();
    recalcular();
    $('#modalPagoPOS').modal('show');
  });

  $carrito.on('input', 'input[data-campo]', function () {
    var i = parseInt($(this).data('fila'), 10);
    var campo = $(this).data('campo');
    if (isNaN(i) || !carrito[i]) return;

    if (campo === 'precio' && !window.POS_PUEDE_EDITAR_PRECIO) return;
    if (campo === 'precio' && $(this).val() === '') return;
    var valor = parseFloat($(this).val());
    if (campo === 'precio' && (!isFinite(valor) || valor <= 0 || valor > 999999)) return;
    if (isNaN(valor) || valor < 0) valor = 0;

    if (campo === 'precio') {
      valor = Math.round(valor * 100) / 100;
      if (valor <= 0) return;
    }
    if (campo === 'cantidad') {
      valor = Math.floor(valor * 10 + 1e-9) / 10;
      if (valor <= 0) return;
    }
    if (campo === 'descuento') {
      var maximo = Math.round(carrito[i].cantidad * carrito[i].precio * 100) / 100;
      if (valor > maximo) {
        valor = maximo;
        $(this).val(num(valor, 2));
      }
    }

    carrito[i][campo] = valor;
    if (campo === 'precio' && carrito[i].descuento > Math.round(carrito[i].cantidad * valor * 100) / 100) {
      carrito[i].descuento = Math.round(carrito[i].cantidad * valor * 100) / 100;
      $(this).closest('tr').find('input[data-campo="descuento"]').val(num(carrito[i].descuento, 2));
    }
    $(this).closest('tr').find('td:eq(4)').text(soles(lineaImporte(carrito[i])));
    recalcular();
  });

  $carrito.on('blur', 'input[data-campo="precio"], input[data-campo="cantidad"]', function () {
    var i = parseInt($(this).data('fila'), 10);
    if (isNaN(i) || !carrito[i]) return;
    var esCantidad = $(this).data('campo') === 'cantidad';
    $(this).val(esCantidad ? num(carrito[i].cantidad, 1) : num(carrito[i].precio, 2));
  });

  $(document).on('click', '.btnQuitarPOS', function () {
    var i = parseInt($(this).data('fila'), 10);
    if (isNaN(i)) return;
    carrito.splice(i, 1);
    pintarCarrito();
  });

  /*---------- PAGOS ----------*/

  function esMetodoEfectivo(id) {
    for (var j = 0; j < metodos.length; j++) {
      if (Number(metodos[j].id) === Number(id)) return Number(metodos[j].es_efectivo) === 1;
    }
    return false;
  }

  var BILLETES_RAPIDOS = [10, 20, 50, 100, 200];

  function pintarPagos() {
    var $box = $('#pagosPOS').empty();

    if (!pagos.length) {
      $box.append('<p class="text-muted">Sin pagos registrados.</p>');
      return;
    }

    for (var i = 0; i < pagos.length; i++) {
      var p = pagos[i];
      var efectivo = esMetodoEfectivo(p.id_metodo_pago);

      var chips = '';
      for (var j = 0; j < metodos.length; j++) {
        var activo = Number(metodos[j].id) === Number(p.id_metodo_pago);
        chips += '<button type="button" class="pos-chip btnMetodoPago' + (activo ? ' active' : '') + '" ' +
          'data-pago="' + i + '" data-metodo="' + metodos[j].id + '" aria-pressed="' + activo + '">' +
          escapar(metodos[j].nombre) + '</button>';
      }

      var rapidos = '';
      var extra = '';
      if (efectivo) {
        rapidos = '<div class="pos-pago-rapidos"><button type="button" class="btn btn-default btn-sm btnMontoRapido" ' +
          'data-pago="' + i + '" data-rapido="exacto">Exacto</button>';
        for (var k = 0; k < BILLETES_RAPIDOS.length; k++) {
          rapidos += '<button type="button" class="btn btn-default btn-sm btnMontoRapido" data-pago="' + i +
            '" data-rapido="' + BILLETES_RAPIDOS[k] + '">' + BILLETES_RAPIDOS[k] + '</button>';
        }
        rapidos += '</div>';
      } else {
        extra = '<input type="text" class="form-control pos-pago-ref" maxlength="60" ' +
          'placeholder="N.° de operación (opcional)" data-pago="' + i + '" data-campo="referencia" ' +
          'value="' + escapar(p.referencia || '') + '">';
      }

      $box.append(
        '<div class="pos-pago" data-pago="' + i + '">' +
          '<div class="pos-pago-metodos" role="group" aria-label="Método de pago">' + chips + '</div>' +
          '<div class="pos-pago-monto">' +
            '<span class="pos-pago-simbolo">' + (efectivo ? 'Recibido S/' : 'Monto S/') + '</span>' +
            '<input type="number" step="0.01" min="0" inputmode="decimal" class="form-control input-lg text-right" ' +
              'data-pago="' + i + '" data-campo="monto" value="' + num(p.monto, 2) + '">' +
            (pagos.length > 1
              ? '<button class="btn btn-danger btnQuitarPago" type="button" title="Quitar este pago" ' +
                'data-pago="' + i + '"><i class="fa fa-times"></i></button>'
              : '') +
          '</div>' +
          rapidos + extra +
        '</div>');
    }
  }

  $(document).on('click', '.btnMetodoPago', function () {
    var i = parseInt($(this).data('pago'), 10);
    if (isNaN(i) || !pagos[i]) return;
    pagos[i].id_metodo_pago = $(this).data('metodo');
    pintarPagos();
    recalcular();
  });

  $(document).on('click', '.btnMontoRapido', function () {
    var i = parseInt($(this).data('pago'), 10);
    if (isNaN(i) || !pagos[i]) return;

    var rapido = String($(this).data('rapido'));
    var monto;
    if (rapido === 'exacto') {
      var otros = 0;
      for (var j = 0; j < pagos.length; j++) {
        if (j !== i) otros += Number(pagos[j].monto) || 0;
      }
      monto = Math.max(0, Math.round((calcularTotales().total - otros) * 100) / 100);
    } else {
      monto = Number(rapido);
    }

    pagosEditados = true;
    pagos[i].monto = monto;
    $('#pagosPOS').find('input[data-pago="' + i + '"][data-campo="monto"]').val(num(monto, 2));
    recalcular();
  });

  function recalcularPagos() {
    var totales = calcularTotales();

    if (!pagosEditados && pagos.length === 1 && Number(pagos[0].monto) !== totales.total) {
      pagos[0].monto = totales.total;
      $('#pagosPOS').find('input[data-pago="0"][data-campo="monto"]').val(num(totales.total, 2));
    }

    var suma = 0;
    for (var i = 0; i < pagos.length; i++) {
      suma += Number(pagos[i].monto) || 0;
    }
    suma = Math.round(suma * 100) / 100;

    var restante = Math.round((totales.total - suma) * 100) / 100;
    var vuelto = Math.round((suma - totales.total) * 100) / 100;

    $('#posTotal').text(soles(totales.total));
    $('#posCarritoSubtotal').text(soles(totales.subtotal));
    $('#posCarritoIgv').text(soles(totales.igv));
    $('#posCarritoTotal').text(soles(totales.total));
    $('#posPagado').text(soles(suma));
    $('#posRestante').text(soles(restante > 0 ? restante : 0));
    $('#posVuelto').text(soles(vuelto > 0 ? vuelto : 0));
    $('#tileRestante').toggleClass('is-falta', restante > 0.009);
    $('#tileVuelto').toggleClass('is-vuelto', vuelto > 0.009);

    return { totales: totales, suma: suma, restante: restante, vuelto: vuelto };
  }

  var confirmando = false;

  /* El boton solo se habilita cuando la venta puede registrarse; el texto indica lo que falta. */
  function actualizarBotonConfirmar() {
    if (confirmando) return;

    var comprobante = $('#comprobantePOS').val();
    var pendiente = '';

    if (!puedeVender || !cajaAbierta) pendiente = 'Abre la caja para registrar ventas.';
    else if (!carrito.length) pendiente = 'Agrega al menos un producto.';
    else if (!comprobante) pendiente = 'Selecciona Nota de venta, Boleta o Factura.';
    else if (!$('#clientePOS').val()) pendiente = 'Selecciona el cliente.';
    else if (comprobante === 'FACTURA' && String($('#clientePOS option:selected').data('tipo')) !== '6') {
      pendiente = 'Para emitir factura selecciona un cliente con RUC.';
    } else {
      var resumen = calcularResumenPagos();
      if (resumen.restante > 0.009) pendiente = 'Falta por cobrar ' + soles(resumen.restante) + '.';
    }

    $('#btnConfirmarVenta').prop('disabled', pendiente !== '');
    $('#estadoBotonVenta').text(pendiente);
  }

  function calcularResumenPagos() {
    var suma = 0;
    for (var i = 0; i < pagos.length; i++) suma += Number(pagos[i].monto) || 0;
    return { restante: Math.round((calcularTotales().total - suma) * 100) / 100 };
  }

  function recalcular() {
    var resumen = recalcularPagos();
    actualizarBotonConfirmar();
    guardarBorradorPOS();
    return resumen;
  }

  $('#clientePOS').on('change', function () {
    actualizarBotonConfirmar();
    guardarBorradorPOS();
  });

  $('#observacionPOS').on('input', guardarBorradorPOS);

  $('#pagosPOS').on('input change', 'input[data-campo], select[data-campo]', function () {
    var i = parseInt($(this).data('pago'), 10);
    var campo = $(this).data('campo');
    if (isNaN(i) || !pagos[i]) return;

    pagos[i][campo] = $(this).val();
    if (campo === 'monto') {
      pagosEditados = true;
      var valor = parseFloat($(this).val());
      pagos[i].monto = isNaN(valor) || valor < 0 ? 0 : valor;
    }
    recalcular();
  });

  $(document).on('click', '.btnQuitarPago', function () {
    var i = parseInt($(this).data('pago'), 10);
    if (isNaN(i)) return;
    pagos.splice(i, 1);
    pagosEditados = true;
    pintarPagos();
    recalcular();
  });

  $('#btnAgregarPago').on('click', function () {
    if (pagos.length >= 10) return;
    pagosEditados = true;
    pagos.push({
      id_metodo_pago: metodos.length ? metodos[0].id : 1,
      monto: 0,
      referencia: ''
    });
    pintarPagos();
    recalcular();
  });

  /*---------- CONFIRMAR VENTA ----------*/

  $('#btnConfirmarVenta').on('click', function () {
    limpiarErrores();

    if (!puedeVender || !cajaAbierta) {
      alertaError('Debes tener una caja abierta para registrar ventas.');
      return;
    }
    if (!carrito.length) {
      $('#modalPagoPOS').find('.help-block[data-error="detalle"]').text('Agrega al menos un producto.');
      return;
    }
    if (!pagos.length) {
      $('#modalPagoPOS').find('.help-block[data-error="pagos"]').text('Indica el metodo de pago.');
      return;
    }

    var resumen = recalcular();
    if (!$('#clientePOS').val()) {
      $('#modalPagoPOS').find('.help-block[data-error="id_cliente"]').text('Selecciona el cliente.');
      return;
    }
    if (!$('#comprobantePOS').val()) {
      $('#modalPagoPOS').find('.help-block[data-error="comprobante"]')
        .text('Selecciona Nota de venta, Boleta o Factura.');
      return;
    }
    if ($('#comprobantePOS').val() === 'FACTURA' &&
        String($('#clientePOS option:selected').data('tipo')) !== '6') {
      $('#modalPagoPOS').find('.help-block[data-error="id_cliente"]')
        .text('Para emitir factura selecciona un cliente con RUC.');
      return;
    }
    if (resumen.restante > 0.009) {
      $('#modalPagoPOS').find('.help-block[data-error="pagos"]')
        .text('Falta por cobrar ' + soles(resumen.restante) + '.');
      return;
    }

    var $btn = $(this);
    confirmando = true;
    $btn.prop('disabled', true);
    $('#estadoBotonVenta').text('Registrando venta...');

    var detalle = carrito.map(function (l) {
      return {
        id_producto: l.id,
        id_presentacion: l.id_presentacion || null,
        cantidad: l.cantidad,
        precio: l.precio,
        descuento: l.descuento
      };
    });

    var pagosLimpios = pagos.map(function (p) {
      return { id_metodo_pago: p.id_metodo_pago, monto: p.monto, referencia: p.referencia || '' };
    });

    var nonce = Date.now().toString(36) + Math.random().toString(36).slice(2, 12);

    post({
      accion: 'registrar',
      nonce: nonce,
      id_cliente: $('#clientePOS').val(),
      detalle: JSON.stringify(detalle),
      pagos: JSON.stringify(pagosLimpios),
      observacion: $('#observacionPOS').val()
    })
      .done(function (r) {
        if (r && r.ok) {
          var texto = r.msg + (Number(r.vuelto) > 0 ? ' Vuelto: ' + soles(r.vuelto) : '');
          var tipoComprobante = $('#comprobantePOS').val();

          carrito = [];
          pagosEditados = false;
          pagos = [{ id_metodo_pago: metodos.length ? metodos[0].id : 1, monto: 0, referencia: '' }];
          descartarBorradorPOS();
          $('#observacionPOS').val('');
          setComprobante('');
          $('#clientePOS').val('').trigger('change.select2');
          $('#buscarProductoPOS').val('');
          $('#resultadosPOS').empty();
          pintarCarrito();
          pintarPagos();
          recalcular();
          cargarMetadatos();
          $('#modalPagoPOS').modal('hide');
          if (historialCargado) cargarHistorial();

          if (tipoComprobante === 'BOLETA' || tipoComprobante === 'FACTURA') {
            emitirComprobanteVenta(r.id, tipoComprobante, texto);
          } else {
            alertaExito(texto, 1800);
            setTimeout(function () {
              window.open('index.php?ruta=ticket&id=' + r.id, '_blank');
              $('#buscarProductoPOS').focus();
            }, 600);
          }
        } else {
          pintarErrores((r && r.errores) || {});
          alertaError((r && r.msg) || 'No se pudo registrar la venta.');
        }
      })
      .fail(function (xhr) {
        var rr = respuesta(xhr);
        pintarErrores(rr.errores);
        alertaError(rr.msg || 'Error de conexion con el servidor.');
      })
      .always(function () {
        confirmando = false;
        actualizarBotonConfirmar();
      });
  });

  /*---------- EMITIR COMPROBANTE DE LA VENTA (NubeFact) ----------

     La venta ya quedo registrada: si la emision falla, el comprobante
     queda pendiente y se puede reintentar o verificar desde el modulo
     Comprobantes sin volver a vender. */

  function emitirComprobanteVenta(idVenta, tipo, textoVenta) {
    $('#estadoBotonVenta').text('Emitiendo comprobante...');

    postComprobantes({ accion: 'emitir', id_venta: idVenta, tipo: tipo })
      .done(function (r) {
        mostrarResultadoEmision(
          idVenta,
          textoVenta,
          r || {},
          !!(r && r.ok && r.estado !== 'PENDIENTE')
        );
      })
      .fail(function (xhr) {
        mostrarResultadoEmision(idVenta, textoVenta, respuesta(xhr), false);
      });
  }

  function mostrarResultadoEmision(idVenta, textoVenta, r, emitido) {
    var pdf = typeof r.pdf === 'string' ? r.pdf.trim() : '';
    if (!/^https?:\/\//i.test(pdf)) pdf = '';

    var rechazado = r.estado === 'RECHAZADA';
    var pendiente = r.estado === 'PENDIENTE';
    var titulo = emitido
      ? 'Venta registrada'
      : (rechazado
        ? 'Venta registrada, comprobante rechazado'
        : 'Venta registrada, pendiente en SUNAT');
    var mensaje = textoVenta + '<br><br>'
      + (r.msg || 'No se pudo emitir el comprobante.');

    if (rechazado) {
      mensaje += '<br><br>El PDF de un comprobante rechazado no tiene validez tributaria.';
    }
    if (pendiente) {
      mensaje += '<br><br>NubeFact aún indica pendiente; no se volverá a enviar mientras no se confirme su estado.';
    }
    if (!pdf) {
      mensaje += '<br><br>NubeFact no devolvió una URL de PDF. No se abrirá un ticket interno para esta boleta o factura.';
    }

    Swal.fire({
      title: titulo,
      html: mensaje,
      icon: emitido ? 'success' : 'warning',
      confirmButtonText: pdf ? 'Abrir PDF de NubeFact' : 'Cerrar'
    }).then(function (res) {
      if (pdf && res && (res.value || res.isConfirmed)) {
        window.open(pdf, '_blank', 'noopener');
      }
      $('#buscarProductoPOS').focus();
    });
  }

  function postComprobantes(datos) {
    return $.ajax({
      url: 'ajax/comprobantes.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  var ayudasComprobante = {
    '': 'Selecciona el tipo de comprobante.',
    NOTA: 'Nota de venta: ticket interno, sin comprobante electrónico.',
    BOLETA: 'Boleta de venta electrónica.',
    FACTURA: 'Factura electrónica: el cliente debe tener RUC.'
  };

  var clienteGenerico = '';

  function setComprobante(valor) {
    valor = valor || '';
    var anterior = $('#comprobantePOS').val();
    $('#comprobantePOS').val(valor);
    if ((valor === 'BOLETA' || valor === 'FACTURA') && valor !== anterior) {
      $('#clientePOS').val('').trigger('change.select2');
    }
    if (valor === 'NOTA' && clienteGenerico) {
      $('#clientePOS').val(clienteGenerico).trigger('change.select2');
      $('#modalPagoPOS').find('.help-block[data-error="id_cliente"]').text('');
    }
    $('.pos-tipo-comprobante button').each(function () {
      var activo = valor !== '' && $(this).attr('data-comprobante') === valor;
      $(this).toggleClass('active btn-success', activo).attr('aria-pressed', activo);
    });
    $('#ayudaComprobantePOS').text(ayudasComprobante[valor]);
    $('#modalPagoPOS').find('.help-block[data-error="comprobante"]').text('');
    actualizarBotonConfirmar();
    guardarBorradorPOS();
  }

  $(document).on('click', '.pos-tipo-comprobante button', function () {
    setComprobante($(this).attr('data-comprobante'));
  });

  /*---------- HISTORIAL ----------*/

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginacionVentas').empty();
    if (totalPaginas <= 1) return;

    function item(pagina, texto, activo, deshabilitado) {
      return '<li class="' + (activo ? ' active' : '') + (deshabilitado ? ' disabled' : '') + '">' +
        '<a href="#" data-pagina="' + pagina + '">' + texto + '</a></li>';
    }

    $ul.append(item(Math.max(1, historial.pagina - 1), '&laquo;', false, historial.pagina <= 1));
    var inicio = Math.max(1, historial.pagina - 2);
    var fin = Math.min(totalPaginas, inicio + 4);
    inicio = Math.max(1, fin - 4);
    for (var i = inicio; i <= fin; i++) {
      $ul.append(item(i, String(i), i === historial.pagina, false));
    }
    $ul.append(item(Math.min(totalPaginas, historial.pagina + 1), '&raquo;',
      false, historial.pagina >= totalPaginas));
  }

  function pintarHistorial(r) {
    var $tbody = $('#tablaVentas');
    var filas = r.datos || [];

    if (!filas.length) {
      $tbody.html('<tr><td colspan="9" class="text-center text-muted">No hay ventas registradas.</td></tr>');
    } else {
      var html = '';
      for (var i = 0; i < filas.length; i++) {
        var v = filas[i];
        var clase = v.estado === 'CONFIRMADA' ? 'label-success' : 'label-danger';

        html += '<tr>' +
          '<td>' + escapar(v.codigo) + '</td>' +
          '<td>' + escapar(String(v.fecha).substring(0, 16)) + '</td>' +
          '<td>' + escapar(v.cliente) + '</td>' +
          '<td>' + escapar(v.metodos || '—') + '</td>' +
          '<td class="text-center">' + (parseInt(v.items, 10) || 0) + '</td>' +
          '<td class="text-right">' + soles(v.total) + '</td>' +
          '<td><span class="label ' + clase + '">' + escapar(v.estado) + '</span></td>' +
          '<td>' + escapar(v.usuario) + '</td>' +
          '<td class="text-center">' +
            '<button class="btn btn-xs btn-info btnVerVenta" data-id="' + v.id + '" title="Ver">' +
              '<i class="fa fa-eye"></i></button> ' +
            '<button class="btn btn-xs btn-default btnDetalleVenta" data-id="' + v.id + '" title="Detalle">' +
              '<i class="fa fa-list-alt"></i></button> ' +
            '<button class="btn btn-xs btn-default btnTicketVenta" data-id="' + v.id + '" title="Ticket">' +
              '<i class="fa fa-print"></i></button>' +
            (puedeAnular && v.estado === 'CONFIRMADA'
              ? ' <button class="btn btn-xs btn-danger btnAnularVenta" data-id="' + v.id + '" title="Anular">' +
                '<i class="fa fa-ban"></i></button>'
              : '') +
          '</td>' +
          '</tr>';
      }
      $tbody.html(html);
    }

    historial.pagina = r.pagina || 1;
    pintarPaginacion(r.paginas || 1);

    var desde = r.total ? ((historial.pagina - 1) * historial.porPagina) + 1 : 0;
    var hasta = Math.min(r.total || 0, desde + filas.length - 1);
    $('#infoVentas').text('Mostrando ' + desde + ' - ' + hasta + ' de ' + (r.total || 0) + ' ventas');
  }

  function cargarHistorial() {
    historialCargado = true;
    $('#tablaVentas').html('<tr><td colspan="9" class="text-center text-muted">Cargando ventas...</td></tr>');

    post({
      accion: 'listar',
      busqueda: historial.busqueda,
      estado: historial.estado,
      fecha_desde: historial.fecha_desde,
      fecha_hasta: historial.fecha_hasta,
      pagina: historial.pagina,
      porPagina: historial.porPagina
    })
      .done(function (r) {
        if (r && r.ok) pintarHistorial(r);
        else $('#tablaVentas').html('<tr><td colspan="9" class="text-center text-danger">No se pudo cargar.</td></tr>');
      })
      .fail(function () {
        $('#tablaVentas').html('<tr><td colspan="9" class="text-center text-danger">Error al consultar.</td></tr>');
      });
  }

  $('#btnFiltrarVentas').on('click', function () {
    historial.busqueda = $('#filtroBusquedaVenta').val();
    historial.estado = $('#filtroEstadoVenta').val();
    historial.fecha_desde = $('#filtroDesdeVenta').val();
    historial.fecha_hasta = $('#filtroHastaVenta').val();
    historial.pagina = 1;
    cargarHistorial();
  });

  $('#filtroBusquedaVenta').on('keypress', function (e) {
    if (e.which === 13) { e.preventDefault(); $('#btnFiltrarVentas').click(); }
  });

  $('#btnLimpiarVentas').on('click', function () {
    $('#filtroBusquedaVenta, #filtroDesdeVenta, #filtroHastaVenta').val('');
    $('#filtroEstadoVenta').val('');
    historial.busqueda = ''; historial.estado = '';
    historial.fecha_desde = ''; historial.fecha_hasta = '';
    historial.pagina = 1;
    cargarHistorial();
  });

  $(document).on('click', '#paginacionVentas a', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    if (!p || p === historial.pagina) return;
    historial.pagina = p;
    cargarHistorial();
  });

  $('a[href="#tabHistorial"]').on('shown.bs.tab', function () {
    if (!historialCargado) cargarHistorial();
  });

  /*---------- VER / TICKET / ANULAR ----------*/

  $(document).on('click', '.btnDetalleVenta', function () {
    var id = parseInt($(this).data('id'), 10);

    post({ accion: 'obtener', id: id })
      .done(function (r) {
        if (!r || !r.ok) { alertaError((r && r.msg) || 'No se pudo cargar la venta.'); return; }

        var v = r.venta;
        var clase = v.estado === 'CONFIRMADA' ? 'label-success' : 'label-danger';
        var html = '<div class="row"><div class="col-md-6">' +
          '<p><strong>Código:</strong> ' + escapar(v.codigo) + '</p>' +
          '<p><strong>Fecha:</strong> ' + escapar(String(v.fecha).substring(0, 16)) + '</p>' +
          '<p><strong>Cliente:</strong> ' + escapar(v.cliente) + '</p>' +
          '</div><div class="col-md-6">' +
          '<p><strong>Estado:</strong> <span class="label ' + clase + '">' + escapar(v.estado) + '</span></p>' +
          '<p><strong>Cajero:</strong> ' + escapar(v.usuario) + '</p>' +
          (v.observacion ? '<p><strong>Nota:</strong> ' + escapar(v.observacion) + '</p>' : '') +
          '</div></div>';

        html += '<div class="table-responsive"><table class="table table-bordered table-condensed">' +
          '<thead><tr><th>Producto</th><th class="text-right">Cant.</th>' +
          '<th class="text-right">Precio</th><th class="text-right">Desc.</th>' +
          '<th class="text-right">Importe</th></tr></thead><tbody>';

        for (var i = 0; i < (v.detalle || []).length; i++) {
          var d = v.detalle[i];
          var pres = d.presentacion_nombre
            ? ' <span class="label label-info">' + escapar(d.presentacion_nombre) + '</span>'
            : '';
          html += '<tr><td>' + escapar(d.producto_nombre) + pres + '</td>' +
            '<td class="text-right">' + num(d.cantidad, 3) + '</td>' +
            '<td class="text-right">' + soles(d.precio_unitario) + '</td>' +
            '<td class="text-right">' + soles(d.descuento) + '</td>' +
            '<td class="text-right">' + soles(d.total) + '</td></tr>';
        }
        html += '</tbody></table></div>';

        html += '<div class="row"><div class="col-md-6">' +
          '<table class="table table-condensed"><tr><td>Subtotal</td><td class="text-right">' + soles(v.subtotal) + '</td></tr>' +
          '<tr><td>IGV</td><td class="text-right">' + soles(v.igv) + '</td></tr>' +
          '<tr><td class="text-bold">TOTAL</td><td class="text-right text-bold">' + soles(v.total) + '</td></tr>' +
          '<tr><td>Pagado</td><td class="text-right">' + soles(v.total_pagado) + '</td></tr>' +
          '<tr><td>Vuelto</td><td class="text-right">' + soles(v.vuelto) + '</td></tr></table>' +
          '</div><div class="col-md-6"><strong>Pagos</strong><ul class="list-unstyled">';

        for (var j = 0; j < (v.pagos || []).length; j++) {
          var p = v.pagos[j];
          html += '<li>' + escapar(p.metodo) + ': <strong>' + soles(p.monto) + '</strong>' +
            (p.referencia ? ' <small class="text-muted">(' + escapar(p.referencia) + ')</small>' : '') + '</li>';
        }
        html += '</ul></div></div>';

        $('#cuerpoVerVenta').html(html);
        $('#modalVerVenta').modal('show');
      })
      .fail(function (xhr) { alertaError(respuesta(xhr).msg || 'Error de conexion.'); });
  });

  function abrirDocumentoVenta(id) {
    var ventana = window.open('about:blank', '_blank');

    if (!ventana) {
      alertaError('Permite ventanas emergentes para abrir el documento de la venta.');
      return;
    }
    ventana.opener = null;

    post({ accion: 'obtener', id: id })
      .done(function (r) {
        if (!r || !r.ok || !r.venta) {
          ventana.close();
          alertaError((r && r.msg) || 'No se pudo cargar la venta.');
          return;
        }

        var comprobante = r.venta.comprobante;
        if (!comprobante) {
          ventana.location.replace('index.php?ruta=ticket&id=' + id);
          return;
        }

        var pdf = typeof comprobante.enlace_del_pdf === 'string'
          ? comprobante.enlace_del_pdf.trim() : '';
        if (!/^https?:\/\//i.test(pdf)) {
          ventana.close();
          alertaError('NubeFact no devolvió un enlace PDF para este comprobante. Revisa su detalle en Comprobantes.');
          return;
        }

        ventana.location.replace(pdf);
      })
      .fail(function (xhr) {
        ventana.close();
        alertaError(respuesta(xhr).msg || 'Error de conexión.');
      });
  }

  $(document).on('click', '.btnVerVenta, .btnTicketVenta', function () {
    abrirDocumentoVenta(parseInt($(this).data('id'), 10));
  });

  $(document).on('click', '.btnAnularVenta', function () {
    limpiarErrores();
    $('#anularVentaId').val(parseInt($(this).data('id'), 10));
    $('#motivoAnulacionVenta').val('');
    $('#modalAnularVenta').modal('show');
    setTimeout(function () { $('#motivoAnulacionVenta').focus(); }, 400);
  });

  $('#formAnularVenta').on('submit', function (e) {
    e.preventDefault();
    $('#formAnularVenta').find('.help-block[data-error]').text('');

    var $btn = $('#btnConfirmarAnularVenta').prop('disabled', true).text('Anulando...');

    post({ accion: 'anular', id: $('#anularVentaId').val(), motivo: $('#motivoAnulacionVenta').val() })
      .done(function (r) {
        if (r && r.ok) {
          $('#modalAnularVenta').modal('hide');
          alertaExito(r.msg || 'Venta anulada.', 1600);
          cargarHistorial();
          cargarMetadatos();
        } else {
          var errores = (r && r.errores) || {};
          $.each(errores, function (campo, mensaje) {
            $('#formAnularVenta').find('.help-block[data-error="' + campo + '"]').text(mensaje);
          });
          alertaError((r && r.msg) || 'No se pudo anular la venta.');
        }
      })
      .fail(function (xhr) {
        var rr = respuesta(xhr);
        $.each(rr.errores || {}, function (campo, mensaje) {
          $('#formAnularVenta').find('.help-block[data-error="' + campo + '"]').text(mensaje);
        });
        alertaError(rr.msg || 'Error de conexion con el servidor.');
      })
      .always(function () { $btn.prop('disabled', false).text('Anular venta'); });
  });

  /*---------- METADATOS ----------*/

  /*---------- CLIENTE (BUSCADOR) ----------*/

  /* Boleta: clientes con DNI (8 digitos) o CLIENTE VARIOS. Factura: RUC (11 digitos). */
  function clienteCoincideConComprobante(el) {
    var tipo = $('#comprobantePOS').val();
    if (!el || !el.value || (tipo !== 'BOLETA' && tipo !== 'FACTURA')) return true;

    var doc = String($(el).attr('data-doc') || '');
    if (tipo === 'FACTURA') return /^\d{11}$/.test(doc);
    return /^\d{8}$/.test(doc) && doc !== '00000000' || String($(el).attr('data-tipo')) === '-';
  }

  if ($.fn.select2) {
    $('#clientePOS').select2({
      width: '100%',
      dropdownParent: $('#modalPagoPOS'),
      placeholder: 'Buscar cliente por nombre o documento',
      matcher: function (params, data) {
        if (data.element && !clienteCoincideConComprobante(data.element)) return null;
        var termino = $.trim(params.term || '').toLowerCase();
        if (!termino || String(data.text).toLowerCase().indexOf(termino) !== -1) return data;
        return null;
      },
      language: {
        noResults: function () { return 'Sin coincidencias'; },
        searching: function () { return 'Buscando...'; }
      }
    });
  }

  function cargarClientes() {
    $.ajax({
      url: 'ajax/clientes.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'listar', estado: 1, porPagina: 200, orden: 'nombre' }
    })
      .done(function (r) {
        var filas = (r && r.datos) || [];
        var $sel = $('#clientePOS');
        $sel.empty().append('<option value="">Seleccione...</option>');
        for (var i = 0; i < filas.length; i++) {
          var c = filas[i];
          $sel.append('<option value="' + c.id + '" data-tipo="' + escapar(c.tipo_documento || '') +
            '" data-doc="' + escapar(c.numero_documento || '') + '">'
            + escapar(c.nombre)
            + (c.numero_documento ? ' (' + escapar(c.numero_documento) + ')' : '') + '</option>');
        }
        /* Cliente del borrador local (si la pagina se refresco) */
        if (clientePendienteBorrador &&
            $sel.find('option[value="' + clientePendienteBorrador + '"]').length) {
          $sel.val(clientePendienteBorrador);
          clientePendienteBorrador = '';
        } else {
          clientePendienteBorrador = '';
          $sel.val('');
        }
        $sel.trigger('change.select2');
        actualizarBotonConfirmar();
      })
      .fail(function () { /* se reintenta */ });
  }

  /*---------- NUEVO CLIENTE DESDE EL PAGO ----------*/

  function seleccionarCliente(c) {
    var $sel = $('#clientePOS');
    if (!$sel.find('option[value="' + c.id + '"]').length) {
      $sel.append('<option value="' + c.id + '" data-tipo="' + escapar(c.tipo_documento || '') +
        '" data-doc="' + escapar(c.numero_documento || '') + '">' + escapar(c.nombre) +
        (c.numero_documento ? ' (' + escapar(c.numero_documento) + ')' : '') + '</option>');
    }
    $sel.val(String(c.id)).trigger('change.select2');
    actualizarBotonConfirmar();
  }

  function clientesAjax(datos) {
    return $.ajax({
      url: 'ajax/clientes.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  $('#btnNuevoClientePOS').on('click', function () {
    $('#nuevoClienteTipo').val($('#comprobantePOS').val() === 'FACTURA' ? '6' : '1');
    $('#nuevoClienteDoc, #nuevoClienteNombre, #nuevoClienteDireccion, #nuevoClienteUbigeo').val('');
    $('#nuevoClienteError').text('');
    $('#modalClientePOS').modal('show');
  });

  $('#modalClientePOS').on('shown.bs.modal', function () {
    $('#nuevoClienteDoc').trigger('focus');
  }).on('hidden.bs.modal', function () {
    if ($('#modalPagoPOS').hasClass('in')) $('body').addClass('modal-open');
  });

  $('#nuevoClienteDoc').on('input', function () {
    this.value = this.value.replace(/\D+/g, '');
  });

  if (window.ConsultaDocumento) {
    ConsultaDocumento.vincular({
      boton: '#btnConsultarClientePOS', tipo: '#nuevoClienteTipo', numero: '#nuevoClienteDoc',
      nombre: '#nuevoClienteNombre', direccion: '#nuevoClienteDireccion', ubigeo: '#nuevoClienteUbigeo'
    });
  }

  $('#btnGuardarClientePOS').on('click', function () {
    var tipo = $('#nuevoClienteTipo').val();
    var doc = $.trim($('#nuevoClienteDoc').val());
    var nombre = $.trim($('#nuevoClienteNombre').val());
    var $btn = $(this);
    var $err = $('#nuevoClienteError').text('');

    if (!new RegExp('^\\d{' + (tipo === '6' ? 11 : 8) + '}$').test(doc)) {
      $err.text(tipo === '6' ? 'El RUC debe tener 11 dígitos.' : 'El DNI debe tener 8 dígitos.');
      return;
    }
    if (nombre.length < 2) {
      $err.text('Indica el nombre o razón social.');
      return;
    }

    $btn.prop('disabled', true);

    /* Si ya existe, se selecciona sin duplicarlo */
    clientesAjax({ accion: 'buscarPOS', busqueda: doc, limite: 5 }).done(function (r) {
      var existente = null;
      var lista = (r && r.clientes) || [];
      for (var i = 0; i < lista.length; i++) {
        if (String(lista[i].numero_documento) === doc) { existente = lista[i]; break; }
      }
      if (existente) {
        seleccionarCliente(existente);
        $('#modalClientePOS').modal('hide');
        alertaExito('El cliente ya existía y quedó seleccionado.', 1200);
        $btn.prop('disabled', false);
        return;
      }

      clientesAjax({
        accion: 'crear', tipo_documento: tipo, numero_documento: doc, nombre: nombre,
        direccion: $('#nuevoClienteDireccion').val(), ubigeo: $('#nuevoClienteUbigeo').val(), estado: 1
      }).done(function (res) {
        if (!res || !res.ok) {
          $err.text((res && res.msg) || 'No se pudo registrar el cliente.');
          return;
        }
        seleccionarCliente({ id: res.id, tipo_documento: tipo, numero_documento: doc, nombre: nombre.toUpperCase() });
        $('#modalClientePOS').modal('hide');
        alertaExito('Cliente agregado y seleccionado.', 1200);
      }).fail(function (xhr) {
        var rr = xhr && xhr.responseJSON || {};
        var e = rr.errores || {};
        $err.text(e.numero_documento || e.nombre || rr.msg || 'Error de conexión con el servidor.');
      }).always(function () { $btn.prop('disabled', false); });
    }).fail(function (xhr) {
      $err.text((xhr && xhr.responseJSON && xhr.responseJSON.msg) || 'Error de conexión con el servidor.');
      $btn.prop('disabled', false);
    });
  });

  /*---------- PRODUCTO CREADO DESDE EL MODAL COMPARTIDO ----------
     El modal vive en vistas/js/nuevo_producto.js (se comparte con
     Nueva compra). Aca solo se agrega el producto al carrito.
     Reutiliza la logica de pistola: limpiar el buscador, dejarlo
     enfocado y refrescar la grilla para el siguiente escaneo. */
  window.alCrearProductoRapido = function (id, datos) {
    $('#buscarProductoPOS').val('').focus();
    buscarProductos();

    post({ accion: 'buscarProducto', busqueda: datos.nombre, limite: 12 }).done(function (res) {
      var productos = (res && res.ok && res.productos) || [];
      for (var i = 0; i < productos.length; i++) {
        if (Number(productos[i].id) === Number(id)) {
          agregarAlCarrito(productos[i]);
          return;
        }
      }
      agregarAlCarrito({
        id: id,
        codigo: '',
        nombre: datos.nombre,
        precio_venta: datos.precio,
        stock: datos.stock
      });
    });
  };
  function cargarMetadatos() {
    return post({ accion: 'metadatos' })
      .done(function (r) {
        if (!r || !r.ok) return;

        var anteriores = metodos;
        metodos = r.metodos_pago || [];

        /* Primera carga: pinta el metodo por defecto del pago */
        if (!anteriores.length && pagos.length && !pagosEditados) {
          pagos[0].id_metodo_pago = metodos.length ? metodos[0].id : 1;
          pintarPagos();
        }

        if (r.cliente_defecto) clienteGenerico = String(r.cliente_defecto.id);

        var nuevaCaja = Number(r.caja_abierta) > 0;
        if (nuevaCaja !== cajaAbierta) {
          cajaAbierta = nuevaCaja;
          window.POS_CAJA_ABIERTA = cajaAbierta;
          actualizarBuscador();
          actualizarBotonConfirmar();
          $('#btnAbrirPagoPOS').prop('disabled', !cajaAbierta || !puedeVender || !carrito.length);
        }
      });
  }

  /*---------- INICIO ----------*/

  pagos = [{ id_metodo_pago: 1, monto: 0, referencia: '' }];

  /* Si la pagina se refresco, recuperar carrito, pagos, cliente,
     comprobante y observacion desde el borrador local. */
  restaurarBorradorPOS();

  cargarMetadatos().always(function () {
    pintarCarrito();
    pintarPagos();
    recalcular();
    actualizarBuscador();
    buscarProductos();
    $('#buscarProductoPOS').focus();
  });

  cargarClientes();
})();
