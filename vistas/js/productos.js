/*=============================================
MODULO: PRODUCTOS
=============================================*/
(function () {
  'use strict';

  var $tbody = $('#tablaProductos');
  if (!$tbody.length) return;

  var DEFECTO = 'vistas/img/productos/default/anonymous.png';
  var productosActuales = [];

  var estado = {
    busqueda: '',
    categoria: '',
    orden_estado: '',
    orden: 'nombre',
    pagina: 1,
    porPagina: 25
  };

  var $form = $('#formProducto');
  var temporalURL = null;
  var imagenProcesada = null;
  var procesandoImagen = false;
  var versionProcesamientoImagen = 0;

  function escapar(texto) {
    return String(texto === null || texto === undefined ? '' : texto)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function formatearStock(v) {
    return (Math.round((parseFloat(v) || 0) * 1000) / 1000).toString();
  }

  /* Los errores llegan como HTTP 4xx/5xx con JSON en responseJSON */
  function respuesta(xhrOuR) {
    var r = xhrOuR;
    if (xhrOuR && xhrOuR.responseJSON) r = xhrOuR.responseJSON;
    if (!r) r = {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function pintarFila(p) {
    var stock = parseFloat(p.stock) || 0;
    var minimo = parseFloat(p.stock_minimo) || 0;
    var activo = String(p.estado) === '1';
    var mini = p.imagen_mini || DEFECTO;
    var full = p.imagen_full || mini;

    /* Estados de stock: negativo = unidades que deben */
    var claseStock, textoStock, tituloStock;
    if (stock < 0) {
      claseStock = 'label-danger';
      textoStock = 'Debe ' + formatearStock(Math.abs(stock));
      tituloStock = 'Unidades vendidas sin existencia (deben reponer)';
    } else if (stock === 0) {
      claseStock = 'label-warning';
      textoStock = 'Sin stock';
      tituloStock = 'Sin existencias';
    } else if (minimo > 0 && stock <= minimo) {
      claseStock = 'label-danger';
      textoStock = formatearStock(stock);
      tituloStock = 'Stock en el minimo';
    } else {
      claseStock = 'label-success';
      textoStock = formatearStock(stock);
      tituloStock = 'Stock suficiente';
    }

    var html = '<tr>' +
      '<td class="text-center">' +
      '<img src="' + escapar(mini) + '" onerror="this.onerror=null;this.src=\'' + DEFECTO + '\'" ' +
      'class="img-thumbnail" data-img-full="' + escapar(full) + '" ' +
      'data-producto-id="' + p.id + '" data-nombre="' + escapar(p.nombre) + '" ' +
      'loading="lazy" decoding="async" ' +
      'style="width:44px;height:44px;object-fit:cover;cursor:zoom-in">' +
      '</td>' +
      '<td><strong>' + escapar(p.codigo) + '</strong></td>' +
      '<td>' + escapar(p.codigo_barras || '—') + '</td>' +
      '<td>' + escapar(p.nombre) +
      (p.marca ? '<br><small class="text-muted">' + escapar(p.marca) + '</small>' : '') +
      '</td>' +
      '<td>' + escapar(p.categoria || 'Sin categoría') + '</td>' +
      '<td class="text-center">' + (p.presentaciones && p.presentaciones.length
        ? '<button type="button" class="btn btn-xs btn-info btnVerPresListado" data-id="' + p.id + '" ' +
          'title="Ver presentaciones"><i class="fa fa-cubes"></i> Ver (' + p.presentaciones.length + ')</button>'
        : '<span class="text-muted">—</span>') + '</td>' +
      '<td class="text-right">' +
      '<span class="label ' + claseStock + '" ' +
      'title="' + tituloStock + '">' + textoStock + '</span></td>' +
      '<td class="text-right">' + Number(p.costo || 0).toFixed(2) + '</td>' +
      '<td class="text-right">S/ ' + Number(p.precio_venta || 0).toFixed(2) + '</td>' +
      '<td>' + (activo
        ? '<span class="label label-success">Activo</span>'
        : '<span class="label label-default">Inactivo</span>') + '</td>' +
      '<td>';

    if (window.tienePerfilAdmin) {
      html += '<div class="btn-group">' +
        '<button class="btn btn-primary btnEditarProducto" data-id="' + p.id + '" title="Editar">' +
        '<i class="fa fa-pencil"></i></button>' +
        '<button class="btn ' + (activo ? 'btn-danger' : 'btn-success') + ' btnEstadoProducto" ' +
        'data-id="' + p.id + '" data-estado="' + (activo ? '0' : '1') + '" ' +
        'data-nombre="' + escapar(p.nombre) + '" ' +
        'title="' + (activo ? 'Desactivar' : 'Activar') + '">' +
        '<i class="fa fa-' + (activo ? 'times' : 'check') + '"></i></button>' +
        '</div>';
    } else {
      html += '<span class="text-muted">—</span>';
    }

    return html + '</td></tr>';
  }

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginacionProductos').empty();
    if (totalPaginas <= 1) return;

    function item(pagina, texto, activo, deshabilitado) {
      return '<li class="' + (activo ? ' active' : '') + (deshabilitado ? ' disabled' : '') + '">' +
        '<a href="#" data-pagina="' + pagina + '">' + texto + '</a></li>';
    }

    $ul.append(item(Math.max(1, estado.pagina - 1), '&laquo;', false, estado.pagina <= 1));

    var inicio = Math.max(1, estado.pagina - 2);
    var fin = Math.min(totalPaginas, inicio + 4);
    inicio = Math.max(1, fin - 4);
    for (var i = inicio; i <= fin; i++) {
      $ul.append(item(i, String(i), i === estado.pagina, false));
    }

    $ul.append(item(Math.min(totalPaginas, estado.pagina + 1), '&raquo;',
      false, estado.pagina >= totalPaginas));
  }

  function cargarProductos() {
    $tbody.html('<tr><td colspan="11" class="text-center text-muted">Cargando productos...</td></tr>');

    $.ajax({
      url: 'ajax/productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: {
        accion: 'listar',
        busqueda: estado.busqueda,
        categoria: estado.categoria,
        estado: estado.orden_estado,
        orden: estado.orden,
        pagina: estado.pagina,
        porPagina: estado.porPagina
      }
    }).done(function (r) {
      if (!r || !r.ok) {
        $tbody.html('<tr><td colspan="11" class="text-center text-danger">No se pudo cargar el listado.</td></tr>');
        return;
      }

      var filas = r.datos || [];
      productosActuales = filas;
      if (!filas.length) {
        $tbody.html('<tr><td colspan="11" class="text-center text-muted">' +
          'No hay productos que coincidan con la búsqueda.</td></tr>');
      } else {
        var html = '';
        for (var i = 0; i < filas.length; i++) html += pintarFila(filas[i]);
        $tbody.html(html);
      }

      estado.pagina = r.pagina || 1;
      pintarPaginacion(r.paginas || 1);

      var desde = r.total ? ((estado.pagina - 1) * estado.porPagina) + 1 : 0;
      var hasta = Math.min(r.total || 0, desde + filas.length - 1);
      $('#infoPagina').text('Mostrando ' + desde + ' - ' + hasta + ' de ' + (r.total || 0) + ' productos');
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      $tbody.html('<tr><td colspan="11" class="text-center text-danger">' +
        escapar(r.msg || 'Error de conexión con el servidor.') + '</td></tr>');
    });
  }

  /* ---------- VER PRESENTACIONES ---------- */

  $(document).on('click', '.btnVerPresListado', function () {
    var id = String($(this).data('id'));
    var producto = null;
    for (var i = 0; i < productosActuales.length; i++) {
      if (String(productosActuales[i].id) === id) { producto = productosActuales[i]; break; }
    }
    if (!producto) return;

    $('#tituloPresentaciones').text('Presentaciones de ' + producto.nombre);
    var lista = producto.presentaciones || [];
    var html;
    if (!lista.length) {
      html = '<p class="text-muted">Este producto no tiene presentaciones.</p>';
    } else {
      html = '<table class="table table-bordered table-striped" style="margin-bottom:0">' +
        '<thead><tr><th>Presentación</th><th>Unidad</th><th class="text-right">Factor</th>' +
        '<th class="text-right">Precio</th></tr></thead><tbody>';
      for (var j = 0; j < lista.length; j++) {
        var pr = lista[j];
        html += '<tr>' +
          '<td><strong>' + escapar(pr.nombre) + '</strong></td>' +
          '<td>' + escapar(pr.unidad_medida || '—') + '</td>' +
          '<td class="text-right">' + Number(pr.factor || 1).toFixed(3) + '</td>' +
          '<td class="text-right">S/ ' + Number(pr.precio_venta || 0).toFixed(2) + '</td>' +
          '</tr>';
      }
      html += '</tbody></table>';
    }
    $('#detallePresentaciones').html(html);
    $('#modalPresentaciones').modal('show');
  });

  /* ---------- FILTROS ---------- */

  var temporizador = null;
  $('#filtroBusqueda').on('keyup change', function () {
    clearTimeout(temporizador);
    var valor = $(this).val();
    temporizador = setTimeout(function () {
      estado.busqueda = valor;
      estado.pagina = 1;
      cargarProductos();
    }, 350);
  });

  $('#filtroCategoria').on('change', function () {
    estado.categoria = $(this).val();
    estado.pagina = 1;
    cargarProductos();
  });

  $('#filtroEstado').on('change', function () {
    estado.orden_estado = $(this).val();
    estado.pagina = 1;
    cargarProductos();
  });

  $('#filtroOrden').on('change', function () {
    estado.orden = $(this).val();
    estado.pagina = 1;
    cargarProductos();
  });

  $(document).on('click', '#paginacionProductos a', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    if (!p || p === estado.pagina) return;
    estado.pagina = p;
    cargarProductos();
    $('html, body').animate({ scrollTop: 0 }, 200);
  });

  /* ---------- VISTA AMPLIADA ---------- */

  var productoImagenModalId = 0;
  var subiendoImagenDesdeModal = false;

  $(document).on('click', '#tablaProductos img[data-img-full]', function () {
    productoImagenModalId = parseInt($(this).attr('data-producto-id'), 10) || 0;
    $('#imagenAmpliada').attr('src', $(this).data('img-full'));
    $('#tituloImagenProducto').text($(this).data('nombre') || 'Imagen');
    $('#modalVerImagen').modal('show');
  });

  $('#btnImagenDesdeArchivos').on('click', function () {
    $('#archivoImagenProducto').trigger('click');
  });

  $('#btnTomarFotoProducto').on('click', function () {
    $('#capturaImagenProducto').trigger('click');
  });

  $('#archivoImagenProducto, #capturaImagenProducto').on('change', function () {
    var input = this;
    var archivo = input.files && input.files[0];
    if (!archivo) return;

    if (!productoImagenModalId) {
      input.value = '';
      alertaError('No se pudo identificar el producto para guardar la imagen.');
      return;
    }

    if (archivo.type && !/^image\/(jpeg|png|webp)$/.test(archivo.type)) {
      input.value = '';
      alertaError('Formato no permitido. Usa JPG, PNG o WebP.');
      return;
    }

    if (subiendoImagenDesdeModal) {
      input.value = '';
      return;
    }

    var formData = new FormData();
    formData.append('accion', 'subirImagen');
    formData.append('id', productoImagenModalId);
    formData.append('_token', window.CSRF_TOKEN);

    subiendoImagenDesdeModal = true;
    $('#btnImagenDesdeArchivos, #btnTomarFotoProducto').prop('disabled', true);

    prepararImagenProducto(archivo).then(function (imagenLista) {
      formData.append('imagen', imagenLista, imagenLista.name);
      $.ajax({
        url: 'ajax/productos.ajax.php',
        method: 'POST',
        dataType: 'json',
        data: formData,
        contentType: false,
        processData: false
      }).done(function (r) {
        if (!r || !r.ok || !r.id) {
          alertaError((r && r.msg) || 'No se pudo subir la imagen.');
          return;
        }

        postAccion({
          accion: 'marcarPrincipal',
          id_imagen: r.id,
          id: productoImagenModalId
        }).done(function (principal) {
          if (!principal || !principal.ok) {
            pintarGaleria(r.imagenes);
            alertaError((principal && principal.msg) ||
              'La imagen se subió, pero no se pudo establecer como portada.');
            return;
          }

          var imagenPrincipal = (principal.imagenes || []).filter(function (imagen) {
            return parseInt(imagen.principal, 10) === 1;
          })[0];

          if (!imagenPrincipal) {
            alertaError('La imagen se guardó, pero no se pudo actualizar la vista previa.');
            return;
          }

          var ruta = imagenPrincipal.ruta;
          $('#imagenAmpliada').attr('src', ruta);
          $('#tablaProductos img[data-img-full]').each(function () {
            var $imagen = $(this);
            var idFila = parseInt($imagen.attr('data-producto-id'), 10);
            if (idFila === productoImagenModalId) {
              $imagen.attr('data-img-full', ruta).attr('src', imagenPrincipal.thumb || ruta);
            }
          });

          if (parseInt($('#productoId').val(), 10) === productoImagenModalId) {
            $('#productoImagenActual').val(ruta);
            $('#previewImagen').attr('src', imagenPrincipal.thumb || ruta);
            $('#btnQuitarImagen').show();
            pintarGaleria(principal.imagenes);
          }

          cargarProductos();
          alertaExito('Imagen actualizada correctamente.', 1400);
        }).fail(function (xhr) {
          pintarGaleria(r.imagenes);
          alertaError(respuesta(xhr).msg || 'La imagen se subió, pero no se pudo establecer como portada.');
        });
      }).fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'No se pudo subir la imagen.');
      }).always(function () {
        input.value = '';
        subiendoImagenDesdeModal = false;
        $('#btnImagenDesdeArchivos, #btnTomarFotoProducto').prop('disabled', false);
      });
    }).catch(function (error) {
      alertaError(error.message || 'No se pudo preparar la imagen.');
      input.value = '';
      subiendoImagenDesdeModal = false;
      $('#btnImagenDesdeArchivos, #btnTomarFotoProducto').prop('disabled', false);
    });
  });

  /* ---------- MODAL PRODUCTO ---------- */

  function limpiarErrores() {
    $form.find('[data-error]').text('');
    $form.find('.form-group').removeClass('has-error');
  }

  function marcarError(campo, mensaje) {
    var $p = $form.find('[data-error="' + campo + '"]');
    if ($p.length) {
      $p.text(mensaje);
      $p.closest('.form-group').addClass('has-error');
    }
  }

  function prepararModal() {
    versionProcesamientoImagen++;
    procesandoImagen = false;
    imagenProcesada = null;
    if (temporalURL) URL.revokeObjectURL(temporalURL);
    temporalURL = null;
    limpiarErrores();
    $form[0].reset();
    $('#previewImagen').attr('src', DEFECTO);
    $('#btnQuitarImagen').hide();
    $('#productoImagenActual').val('');
    $('#grupoGaleria').hide();
    $('#galeriaImagenes').empty();
    $('#tablaPresentaciones').empty();
    $('#modalProducto').modal('show');
  }

  /* ---------- PRESENTACIONES DEL PRODUCTO ---------- */

  function pintarFilaPresentacion(item, abierta) {
    item = item || {};
    var nombre = escapar(item.nombre || '');
    var factor = item.factor !== undefined && item.factor !== null ? item.factor : 1;
    var precio = item.precio_venta !== undefined && item.precio_venta !== null ? item.precio_venta : 0;
    var unidad = item.unidad_medida || 'NIU';

    return '<div class="lp-fila' + (abierta !== false ? ' abierta' : '') + '">' +
      '<div class="lp-grid">' +
        '<button type="button" class="lp-toggle" title="Ver precio"><i class="fa fa-chevron-right"></i></button>' +
        '<select class="form-control input-sm pres-unidad">' +
          opcionesUnidadMedida(unidad) + '</select>' +
        '<input type="text" class="form-control input-sm pres-nombre" maxlength="30" ' +
          'placeholder="Ej. X CUARTO" value="' + nombre + '">' +
        '<input type="number" class="form-control input-sm pres-factor" step="0.001" min="0.001" ' +
          'value="' + escapar(String(factor)) + '">' +
        '<button type="button" class="btn btn-sm btn-danger lp-eliminar btnQuitarPresentacion" ' +
          'title="Quitar"><i class="fa fa-trash"></i></button>' +
      '</div>' +
      '<div class="lp-detalle">' +
        '<label>Precio <small class="text-muted">(con IGV)</small></label>' +
        '<input type="number" class="form-control input-sm pres-precio" step="0.01" min="0" ' +
          'value="' + escapar(String(Number(precio).toFixed(2))) + '">' +
      '</div>' +
      '</div>';
  }

  function pintarPresentaciones(lista) {
    var $lista = $('#tablaPresentaciones').empty();
    if (!lista || !lista.length) return;
    for (var i = 0; i < lista.length; i++) {
      $lista.append(pintarFilaPresentacion(lista[i], i === 0));
    }
  }

  $('#btnAgregarPresentacion').on('click', function () {
    $('#tablaPresentaciones').append(pintarFilaPresentacion(null, true));
  });

  $(document).on('click', '.lp-toggle', function () {
    $(this).closest('.lp-fila').toggleClass('abierta');
  });

  $(document).on('click', '.btnQuitarPresentacion', function () {
    $(this).closest('.lp-fila').remove();
  });

  /* Filas con nombre vacio se ignoran; el resto lo valida el servidor. */
  function recolectarPresentaciones() {
    var lista = [];
    $('#tablaPresentaciones .lp-fila').each(function () {
      var nombre = $.trim($(this).find('.pres-nombre').val() || '');
      if (!nombre) return;
      lista.push({
        nombre: nombre,
        factor: $(this).find('.pres-factor').val(),
        unidad_medida: $(this).find('.pres-unidad').val() || 'NIU',
        precio_venta: $(this).find('.pres-precio').val()
      });
    });
    return lista;
  }

  /* ---------- GALERIA DE IMAGENES ---------- */

  function pintarGaleria(imagenes) {
    var $galeria = $('#galeriaImagenes').empty();
    if (!imagenes || !imagenes.length) {
      $galeria.append('<div class="col-xs-12"><p class="text-muted" style="font-size:12px">'
        + 'Este producto no tiene imagenes.</p></div>');
      return;
    }

    for (var i = 0; i < imagenes.length; i++) {
      var im = imagenes[i];
      var src = im.existe ? (im.thumb || im.ruta) : DEFECTO;
      var html = '<div class="col-xs-4" style="margin-bottom:8px;text-align:center">'
        + '<img src="' + escapar(src) + '" class="img-thumbnail" loading="lazy" decoding="async" '
        + 'style="width:100%;height:74px;object-fit:cover">'
        + '<div style="margin-top:3px">';
      if (parseInt(im.principal, 10) === 1) {
        html += '<span class="label label-success">Portada</span>';
      } else if (im.id > 0) {
        html += '<button type="button" class="btn btn-xs btn-default btnPortadaImagen" '
          + 'data-id="' + im.id + '" data-producto="' + im.id_producto + '" '
          + 'title="Usar como portada"><i class="fa fa-star"></i></button>';
      }
      if (im.id > 0) {
        html += ' <button type="button" class="btn btn-xs btn-danger btnBorrarImagenGaleria" '
          + 'data-id="' + im.id + '" data-producto="' + im.id_producto + '" '
          + 'title="Eliminar imagen"><i class="fa fa-trash"></i></button>';
      }
      html += '</div></div>';
      $galeria.append(html);
    }
  }

  function cargarGaleria(id) {
    $.ajax({
      url: 'ajax/productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'listarImagenes', id: id, _token: window.CSRF_TOKEN }
    }).done(function (r) {
      if (r && r.ok) {
        pintarGaleria(r.imagenes);
      }
    });
  }

  $('#btnAgregarImagen').on('click', function () {
    $('#productoImagenExtra').trigger('click');
  });

  $('#productoImagenExtra').on('change', function () {
    var input = this;
    var id = parseInt($('#productoId').val(), 10);
    if (!id || !input.files || !input.files.length) return;

    var $btn = $('#btnAgregarImagen').prop('disabled', true)
      .html('<i class="fa fa-spinner fa-spin"></i> Subiendo...');

    prepararImagenProducto(input.files[0]).then(function (imagenLista) {
      var formData = new FormData();
      formData.append('accion', 'subirImagen');
      formData.append('id', id);
      formData.append('_token', window.CSRF_TOKEN);
      formData.append('imagen', imagenLista, imagenLista.name);

      $.ajax({
        url: 'ajax/productos.ajax.php',
        method: 'POST',
        dataType: 'json',
        data: formData,
        contentType: false,
        processData: false
      }).done(function (r) {
        if (!r || !r.ok) {
          alertaError((r && r.msg) || 'No se pudo subir la imagen.');
          return;
        }
        pintarGaleria(r.imagenes);
        alertaExito(r.msg || 'Imagen agregada.', 1200);
      }).fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexion con el servidor.');
      }).always(function () {
        input.value = '';
        $btn.prop('disabled', false).html('<i class="fa fa-plus"></i> Agregar imagen');
      });
    }).catch(function (error) {
      alertaError(error.message || 'No se pudo preparar la imagen.');
      input.value = '';
      $btn.prop('disabled', false).html('<i class="fa fa-plus"></i> Agregar imagen');
    });
  });

  $(document).on('click', '.btnPortadaImagen', function () {
    var $btn = $(this);
    postAccion({
      accion: 'marcarPrincipal',
      id_imagen: $btn.data('id'),
      id: $btn.data('producto')
    }, function (r) {
      if (r && r.ok) {
        pintarGaleria(r.imagenes);
        cargarProductos();
      } else {
        alertaError((r && r.msg) || 'No se pudo actualizar la portada.');
      }
    });
  });

  $(document).on('click', '.btnBorrarImagenGaleria', function () {
    var $btn = $(this);
    var idImagen = $btn.data('id');
    var idProducto = $btn.data('producto');

    alertaConfirmar(
      '¿Eliminar imagen?',
      'Se borrará la imagen del producto. Esta acción no se puede deshacer.',
      function () {
        postAccion({
          accion: 'eliminarImagenGaleria',
          id_imagen: idImagen,
          id: idProducto
        }, function (r) {
          if (r && r.ok) {
            pintarGaleria(r.imagenes);
            cargarProductos();
            alertaExito(r.msg || 'Imagen eliminada.', 1200);
          } else {
            alertaError((r && r.msg) || 'No se pudo eliminar la imagen.');
          }
        });
      }
    );
  });

  function postAccion(datos, callback) {
    return $.ajax({
      url: 'ajax/productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    }).done(callback);
  }

  $('#btnNuevoProducto').on('click', function () {
    $('#productoAccion').val('crear');
    $('#productoId').val('');
    $('#tituloProducto').text('Nuevo producto');
    $('#grupoStockInicial').show();
    $('#colStockInicial').show();
    $('#productoCodigo').prop('readonly', false);
    prepararModal();
  });

  $('#btnNuevaCategoriaProducto').on('click', function () {
    window.location.href = 'categorias';
  });

  $(document).on('click', '.btnEditarProducto', function () {
    var id = $(this).data('id');
    $('#productoAccion').val('editar');
    $('#productoId').val(id);
    $('#tituloProducto').text('Editar producto');
    /* Se oculta SOLO el stock inicial (no aplica al editar);
       unidad de medida y afectacion al IGV siguen visibles. */
    $('#grupoStockInicial').show();
    $('#colStockInicial').hide();
    prepararModal();
    $('#btnGuardarProducto').prop('disabled', true).text('Cargando...');

    $.ajax({
      url: 'ajax/productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'obtener', id: id }
    }).done(function (r) {
      var p = r && r.producto;
      if (!r || !r.ok || !p) {
        $('#modalProducto').modal('hide');
        alertaError((r && r.msg) || 'No se pudo cargar el producto');
        return;
      }
      $('#productoCodigo').prop('readonly', true).val(p.codigo);
      $('#productoBarras').val(p.codigo_barras || '');
      $('#productoNombre').val(p.nombre);
      $('#productoCategoria').val(p.id_categoria || '');
      $('#productoPrecioCompra').val(p.precio_compra);
      $('#productoPrecioVenta').val(p.precio_venta);
      $('#productoStockMinimo').val(p.stock_minimo);
      $('#productoUnidad').val(p.unidad_medida || 'NIU');
      $('#productoTipoIgv').val(String(p.tipo_igv || '1'));
      $('#productoEstado').val(String(p.estado));
      $('#productoDescripcion').val(p.descripcion || '');
      $form.find('[name="marca"]').val(p.marca || '');
      $form.find('[name="codigo_producto_sunat"]').val(p.codigo_producto_sunat || '');
      $('#productoImagenActual').val(p.imagen || '');

      var mini = p.imagen_mini || '';
      $('#previewImagen').attr('src', mini || DEFECTO);
      $('#btnQuitarImagen').toggle(!!mini);

      /* Galeria disponible solo para productos ya guardados */
      $('#grupoGaleria').show();
      cargarGaleria(p.id);

      pintarPresentaciones(p.presentaciones);
    }).fail(function (xhr) {
      $('#modalProducto').modal('hide');
      alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
    }).always(function () {
      $('#btnGuardarProducto').prop('disabled', false).text('Guardar producto');
    });
  });

  $(document).on('click', '.btnEstadoProducto', function () {
    var id = $(this).data('id');
    var nuevo = String($(this).data('estado'));
    var nombre = $(this).data('nombre');

    alertaConfirmar(
      nuevo === '1' ? '¿Activar producto?' : '¿Desactivar producto?',
      'Se actualizará el estado de "' + nombre + '".',
      function () {
        $.ajax({
          url: 'ajax/productos.ajax.php',
          method: 'POST',
          dataType: 'json',
          data: { accion: 'cambiarEstado', id: id, estado: nuevo, _token: window.CSRF_TOKEN }
        }).done(function (r) {
          if (r && r.ok) {
            alertaExito(r.msg || 'Actualizado', 1200).then(function () { cargarProductos(); });
          } else {
            alertaError((r && r.msg) || 'No se pudo actualizar');
          }
        }).fail(function (xhr) {
          alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
        });
      }
    );
  });

  /* ---------- PREVIEW IMAGEN LOCAL ---------- */

  $('#productoImagen').on('change', function () {
    var input = this;
    var archivo = input.files && input.files[0];
    if (!archivo) return;

    var version = ++versionProcesamientoImagen;
    imagenProcesada = null;
    if (archivo.type && !/^image\/(jpeg|png|webp)$/.test(archivo.type)) {
      alertaError('Formato no permitido. Usa JPG, PNG o WebP.');
      input.value = '';
      procesandoImagen = false;
      $('#btnGuardarProducto').prop('disabled', false);
      return;
    }

    procesandoImagen = true;
    $('#btnGuardarProducto').prop('disabled', true);
    prepararImagenProducto(archivo).then(function (imagenLista) {
      if (version !== versionProcesamientoImagen) return;
      imagenProcesada = imagenLista;
      if (temporalURL) URL.revokeObjectURL(temporalURL);
      temporalURL = URL.createObjectURL(imagenLista);
      $('#previewImagen').attr('src', temporalURL);
      $('#btnQuitarImagen').show();
    }).catch(function (error) {
      if (version !== versionProcesamientoImagen) return;
      alertaError(error.message || 'No se pudo preparar la imagen.');
      input.value = '';
    }).then(function () {
      if (version !== versionProcesamientoImagen) return;
      procesandoImagen = false;
      $('#btnGuardarProducto').prop('disabled', false);
    });
  });

  $('#btnQuitarImagen').on('click', function () {
    versionProcesamientoImagen++;
    procesandoImagen = false;
    imagenProcesada = null;
    $('#productoImagenActual').val('');
    $('#previewImagen').attr('src', DEFECTO);
    $('#productoImagen').val('');
    $('#btnGuardarProducto').prop('disabled', false);
    $(this).hide();
  });

  /* ---------- GUARDAR ---------- */

  $form.on('submit', function (e) {
    e.preventDefault();
    if (procesandoImagen) {
      alertaAdvertencia('Espera a que termine de preparar la imagen.');
      return;
    }
    limpiarErrores();

    var btn = $('#btnGuardarProducto');
    btn.prop('disabled', true).text('Guardando...');

    var formData = new FormData($form[0]);
    formData.delete('imagen');
    if (imagenProcesada) {
      formData.append('imagen', imagenProcesada, imagenProcesada.name);
    }
    formData.append('presentaciones', JSON.stringify(recolectarPresentaciones()));

    $.ajax({
      url: 'ajax/productos.ajax.php',
      method: 'POST',
      data: formData,
      dataType: 'json',
      processData: false,
      contentType: false,
      cache: false
    }).done(function (r) {
      if (r && r.ok) {
        $('#modalProducto').modal('hide');
        alertaExito(r.msg || 'Producto guardado', 1200).then(function () { cargarProductos(); });
      } else {
        var errores = (r && r.errores) || {};
        Object.keys(errores).forEach(function (k) { marcarError(k, errores[k]); });
        alertaError((r && r.msg) || 'Revisa los campos marcados.');
      }
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      var errores = r.errores || {};
      Object.keys(errores).forEach(function (k) { marcarError(k, errores[k]); });
      alertaError(r.msg || 'Revisa los campos marcados.');
    }).always(function () {
      btn.prop('disabled', false).text('Guardar producto');
    });
  });

  cargarProductos();
})();
