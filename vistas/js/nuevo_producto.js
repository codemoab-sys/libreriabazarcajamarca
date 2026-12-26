/*=============================================
ALTA RAPIDA DE PRODUCTO (compartida)
Se usa desde el Punto de Venta y desde Nueva compra.

FLUJO DE PISTOLA: al abrir, el foco va al codigo de
barras para escanear; Enter salta al nombre.

Al registrar, avisa a la pagina con:
  window.alCrearProductoRapido(id, { nombre, precio, stock, categoria })
para que cada una haga lo suyo (agregar al carrito o a la compra).
=============================================*/
(function (w, $) {
  'use strict';

  var $modal = $('#modalProductoPOS');
  if (!$modal.length) return;

  var $btnGuardar = $('#btnGuardarProductoPOS');
  var $error = $('#nuevoProductoError');
  var imagenProcesadaRapida = null;
  var urlVistaPreviaRapida = null;
  var procesandoImagenRapida = false;
  var versionImagenRapida = 0;

  /* ---------- PRESENTACIONES (opcional) ---------- */

  function filaPresentacionRAP() {
    var unidad = $('#nuevoProductoUnidad').val() || 'NIU';
    return '<tr>' +
      '<td><input type="text" class="form-control input-sm rap-nombre" maxlength="30" ' +
        'placeholder="Ej. PAQUETE"></td>' +
      '<td><input type="number" class="form-control input-sm rap-factor" step="0.001" ' +
        'min="0.001" value="1"></td>' +
      '<td><select class="form-control input-sm rap-unidad">' +
        opcionesUnidadMedida(unidad) + '</select></td>' +
      '<td><input type="number" class="form-control input-sm rap-precio" step="0.01" ' +
        'min="0" value="0.00"></td>' +
      '<td class="text-center"><button type="button" class="btn btn-xs btn-danger btnQuitarPresRAP" ' +
        'title="Quitar"><i class="fa fa-times"></i></button></td>' +
      '</tr>';
  }

  $('#btnTogglePresRAP').on('click', function () {
    var $area = $('#areaPresRAP');
    $area.slideToggle(120);
    var abierto = $area.is(':visible');
    $(this).attr('aria-expanded', abierto ? 'true' : 'false')
      .find('.fa-caret-down').toggleClass('fa-caret-up', abierto);
  });

  $('#btnAddPresRAP').on('click', function () {
    $('#tablaPresRAP tbody').append(filaPresentacionRAP());
    $('#tablaPresRAP tbody tr:last .rap-nombre').trigger('focus');
  });

  $(document).on('click', '.btnQuitarPresRAP', function () {
    $(this).closest('tr').remove();
  });

  /* Filas con nombre vacio se ignoran; el resto lo valida el servidor. */
  function recolectarPresentacionesRAP() {
    var lista = [];
    $('#tablaPresRAP tbody tr').each(function () {
      var nombre = $.trim($(this).find('.rap-nombre').val() || '');
      if (!nombre) return;
      lista.push({
        nombre: nombre,
        factor: $(this).find('.rap-factor').val(),
        unidad_medida: $(this).find('.rap-unidad').val() || 'NIU',
        precio_venta: $(this).find('.rap-precio').val()
      });
    });
    return lista;
  }

  /* ---------- ABRIR / LIMPIAR ---------- */

  $('#btnNuevoProductoPOS').on('click', function () {
    versionImagenRapida++;
    procesandoImagenRapida = false;
    imagenProcesadaRapida = null;
    if (urlVistaPreviaRapida) URL.revokeObjectURL(urlVistaPreviaRapida);
    urlVistaPreviaRapida = null;
    $('#nuevoProductoNombre, #nuevoProductoPrecio').val('');
    $('#nuevoProductoBarras').val('');
    $('#nuevoProductoPrecioCompra').val('0');
    $('#nuevoProductoCategoria').val('0');
    $('#nuevoProductoUnidad').val('NIU');
    $('#nuevoProductoStock').val('0');
    $('#nuevoProductoImagen').val('');
    $('#nuevoProductoImagenPreview').hide().removeAttr('src');
    $('#tablaPresRAP tbody').empty();
    $('#areaPresRAP').hide();
    $('#btnTogglePresRAP').attr('aria-expanded', 'false')
      .find('.fa-caret-down').removeClass('fa-caret-up');
    $error.text('');
    $modal.modal('show');
  });

  /* PISTOLA: primero se escanea el codigo; si ya viene precargado
     (flujo "crear con este codigo"), el foco va directo al nombre. */
  $modal.on('shown.bs.modal', function () {
    if (!$('#nuevoProductoBarras').val()) {
      $('#nuevoProductoBarras').trigger('focus');
    } else {
      $('#nuevoProductoNombre').trigger('focus');
    }
  });

  /* Enter en el codigo de barras (la pistola envia Enter) -> nombre */
  $('#nuevoProductoBarras').on('keydown', function (e) {
    if (e.which === 13 || e.key === 'Enter') {
      e.preventDefault();
      $('#nuevoProductoNombre').trigger('focus');
    }
  });

  /* Enter en el nombre -> precio */
  $('#nuevoProductoNombre').on('keydown', function (e) {
    if (e.which === 13 || e.key === 'Enter') {
      e.preventDefault();
      $('#nuevoProductoPrecio').trigger('focus').select();
    }
  });

  $('#nuevoProductoImagen').on('change', function () {
    var input = this;
    var archivo = input.files && input.files[0];
    var $img = $('#nuevoProductoImagenPreview');
    if (!archivo) {
      versionImagenRapida++;
      imagenProcesadaRapida = null;
      procesandoImagenRapida = false;
      if (urlVistaPreviaRapida) URL.revokeObjectURL(urlVistaPreviaRapida);
      urlVistaPreviaRapida = null;
      $img.hide().removeAttr('src');
      return;
    }

    var version = ++versionImagenRapida;
    imagenProcesadaRapida = null;
    if (urlVistaPreviaRapida) URL.revokeObjectURL(urlVistaPreviaRapida);
    urlVistaPreviaRapida = null;
    procesandoImagenRapida = true;
    prepararImagenProducto(archivo).then(function (imagenLista) {
      if (version !== versionImagenRapida) return;
      imagenProcesadaRapida = imagenLista;
      urlVistaPreviaRapida = URL.createObjectURL(imagenLista);
      $img.attr('src', urlVistaPreviaRapida).show();
    }).catch(function (error) {
      if (version !== versionImagenRapida) return;
      $error.text(error.message || 'No se pudo preparar la imagen.');
      input.value = '';
      $img.hide().removeAttr('src');
    }).then(function () {
      if (version === versionImagenRapida) procesandoImagenRapida = false;
    });
  });

  /* ---------- GUARDAR ---------- */

  $btnGuardar.on('click', function () {
    if (w.POS_PUEDE_CREAR_PRODUCTO !== true) return;
    if (procesandoImagenRapida) {
      $error.text('Espera a que termine de preparar la imagen.');
      return;
    }

    var $btn = $(this);
    $error.text('');
    var nombre = $.trim($('#nuevoProductoNombre').val());
    var barras = $.trim($('#nuevoProductoBarras').val());
    var precio = parseFloat($('#nuevoProductoPrecio').val());
    var precioCompra = parseFloat($('#nuevoProductoPrecioCompra').val());
    var stock = parseFloat($('#nuevoProductoStock').val());
    var categoria = parseInt($('#nuevoProductoCategoria').val(), 10) || 0;
    var unidad = $('#nuevoProductoUnidad').val() || 'NIU';
    var presentaciones = recolectarPresentacionesRAP();

    if (nombre.length < 2) {
      $error.text('Indica el nombre del producto.');
      $('#nuevoProductoNombre').trigger('focus');
      return;
    }
    if (!isFinite(precio) || precio <= 0) {
      $error.text('Indica un precio de venta mayor a cero.');
      $('#nuevoProductoPrecio').trigger('focus');
      return;
    }
    if (!isFinite(precioCompra) || precioCompra < 0) precioCompra = 0;
    if (!isFinite(stock) || stock < 0) stock = 0;

    $btn.prop('disabled', true);

    var fd = new FormData();
    fd.append('_token', w.CSRF_TOKEN);
    fd.append('accion', 'crearProducto');
    fd.append('nombre', nombre);
    fd.append('codigo_barras', barras);
    fd.append('id_categoria', categoria);
    fd.append('precio_venta', precio);
    fd.append('precio_compra', precioCompra);
    fd.append('stock', stock);
    fd.append('stock_minimo', 0);
    fd.append('unidad_medida', unidad);
    fd.append('tipo_igv', 1);
    fd.append('estado', 1);
    fd.append('presentaciones', JSON.stringify(presentaciones));
    var inputImagen = $('#nuevoProductoImagen')[0];
    if (inputImagen && inputImagen.files && inputImagen.files[0]) {
      fd.append('imagen', imagenProcesadaRapida || inputImagen.files[0],
        (imagenProcesadaRapida || inputImagen.files[0]).name);
    }

    $.ajax({
      url: 'ajax/pos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: fd,
      processData: false,
      contentType: false
    }).done(function (r) {
      if (!r || !r.ok) {
        var errores = (r && r.errores) || {};
        $error.text(errores.nombre || errores.codigo || errores.codigo_barras ||
          errores.precio_venta || errores.presentaciones ||
          errores.unidad_medida || errores.id_categoria || (r && r.msg) ||
          'No se pudo registrar el producto.');
        return;
      }

      $modal.modal('hide');
      alertaExito('Producto registrado.', 1200);

      if (typeof w.alCrearProductoRapido === 'function') {
        w.alCrearProductoRapido(r.id, {
          nombre: nombre,
          precio: precio,
          stock: stock,
          categoria: categoria
        });
      }
    }).fail(function (xhr) {
      var data = (xhr && xhr.responseJSON) || {};
      var errs = data.errores || {};
      $error.text(errs.nombre || errs.codigo || errs.codigo_barras ||
        errs.precio_venta || errs.presentaciones ||
        errs.unidad_medida || errs.id_categoria || data.msg ||
        'Error de conexión con el servidor.');
    }).always(function () {
      $btn.prop('disabled', false);
    });
  });
})(window, jQuery);
