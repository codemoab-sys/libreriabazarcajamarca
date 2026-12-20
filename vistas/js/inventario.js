/*=============================================
MODULO: INVENTARIO (EXISTENCIAS + KARDEX)
=============================================*/
(function () {
  'use strict';

  var $tablaExist = $('#tablaExistencias');
  if (!$tablaExist.length) return;

  var $tablaKardex = $('#tablaKardex');
  var puedeAjustar = window.puedeAjustarInventario === true;

  var existencias = { pagina: 1, porPagina: 25, busqueda: '', id_categoria: '', alerta: '' };
  var kardex = { pagina: 1, porPagina: 25, busqueda: '', tipo: '', fecha_desde: '', fecha_hasta: '' };

  var kardexCargado = false;

  var ETIQUETAS_TIPO = {
    INICIAL: 'label-default',
    ENTRADA_COMPRA: 'label-success',
    ANULACION_COMPRA: 'label-warning',
    SALIDA_VENTA: 'label-danger',
    ANULACION_VENTA: 'label-info',
    AJUSTE: 'label-primary'
  };

  /*---------- UTILIDADES ----------*/

  function escapar(texto) {
    return String(texto === null || texto === undefined ? '' : texto)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function soles(valor) {
    return 'S/ ' + Number(valor || 0).toFixed(2);
  }

  function cantidadTexto(valor) {
    return String(Number(valor || 0).toFixed(3)).replace(/\.?0+$/, '');
  }

  function respuesta(xhr) {
    var r = (xhr && xhr.responseJSON) || {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/inventario.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function pintarPaginacion($ul, pagina, paginas, contexto) {
    $ul.empty();
    if (paginas <= 1) return;

    function item(p, texto, activo, deshabilitado) {
      return '<li class="' + (activo ? ' active' : '') + (deshabilitado ? ' disabled' : '') + '">' +
        '<a href="#" data-contexto="' + contexto + '" data-pagina="' + p + '">' + texto + '</a></li>';
    }

    $ul.append(item(Math.max(1, pagina - 1), '&laquo;', false, pagina <= 1));

    var inicio = Math.max(1, pagina - 2);
    var fin = Math.min(paginas, inicio + 4);
    inicio = Math.max(1, fin - 4);
    for (var i = inicio; i <= fin; i++) {
      $ul.append(item(i, String(i), i === pagina, false));
    }
    $ul.append(item(Math.min(paginas, pagina + 1), '&raquo;', false, pagina >= paginas));
  }

  /*---------- RESUMEN ----------*/

  function cargarResumen() {
    post({ accion: 'resumen' }).done(function (r) {
      if (!r || !r.ok || !r.resumen) return;
      var s = r.resumen;
      $('#kpiProductos').text(String(s.productos || 0));
      $('#kpiBajoStock').text(String(s.bajo_stock || 0));
      $('#kpiSinStock').text(String(s.sin_stock || 0));
      $('#kpiDeben').text(String(s.deben || 0));
      $('#kpiValorizado').text(soles(s.valorizado));
    });
  }

  /*---------- EXISTENCIAS ----------*/

  function pintarExistencias(r) {
    var filas = r.datos || [];

    if (!filas.length) {
      $tablaExist.html('<tr><td colspan="9" class="text-center text-muted">' +
        'No se encontraron productos con esos criterios.</td></tr>');
    } else {
      var html = '';
      for (var i = 0; i < filas.length; i++) {
        var p = filas[i];
        var stock = Number(p.stock);
        var minimo = Number(p.stock_minimo);
        var clase, texto;

        if (Number(p.estado) !== 1) {
          clase = 'label-default'; texto = 'Inactivo';
        } else if (stock < 0) {
          /* Stock negativo = unidades vendidas que deben reponer */
          clase = 'label-danger';
          texto = 'Debe ' + cantidadTexto(Math.abs(stock));
        } else if (stock === 0) {
          clase = 'label-danger'; texto = 'Sin stock';
        } else if (stock <= minimo) {
          clase = 'label-warning'; texto = 'Stock mínimo';
        } else {
          clase = 'label-success'; texto = 'Disponible';
        }

        html += '<tr>' +
          '<td>' + escapar(p.codigo) + '</td>' +
          '<td>' + escapar(p.nombre) +
            '<br><small class="text-muted">' + escapar(p.unidad_medida || '') + '</small></td>' +
          '<td>' + escapar(p.categoria || '—') + '</td>' +
          '<td class="text-right text-bold">' + cantidadTexto(p.stock) + '</td>' +
          '<td class="text-right">' + cantidadTexto(p.stock_minimo) + '</td>' +
          '<td class="text-right">' + soles(p.precio_compra) + '</td>' +
          '<td class="text-right">' + soles(Number(p.stock) * Number(p.precio_compra)) + '</td>' +
          '<td><span class="label ' + clase + '">' + texto + '</span></td>' +
          '<td class="text-center">' +
            '<button class="btn btn-xs btn-info btnVerMovimientos" data-id="' + p.id + '" title="Ver movimientos">' +
              '<i class="fa fa-history"></i></button> ' +
            (puedeAjustar
              ? '<button class="btn btn-xs btn-warning btnAjustar" data-id="' + p.id + '" ' +
                'data-nombre="' + escapar(p.nombre) + '" data-stock="' + cantidadTexto(p.stock) + '" ' +
                'title="Ajustar stock"><i class="fa fa-sliders"></i></button>'
              : '') +
          '</td>' +
          '</tr>';
      }
      $tablaExist.html(html);
    }

    existencias.pagina = r.pagina || 1;
    pintarPaginacion($('#paginacionExistencias'), r.pagina || 1, r.paginas || 1, 'existencias');

    var desde = r.total ? ((existencias.pagina - 1) * existencias.porPagina) + 1 : 0;
    var hasta = Math.min(r.total || 0, desde + filas.length - 1);
    $('#infoExistencias').text('Mostrando ' + desde + ' - ' + hasta + ' de ' + (r.total || 0) + ' productos');
  }

  function cargarExistencias() {
    $tablaExist.html('<tr><td colspan="9" class="text-center text-muted">Cargando existencias...</td></tr>');

    post({
      accion: 'existencias',
      busqueda: existencias.busqueda,
      id_categoria: existencias.id_categoria,
      alerta: existencias.alerta,
      pagina: existencias.pagina,
      porPagina: existencias.porPagina
    })
      .done(function (r) {
        if (r && r.ok) pintarExistencias(r);
        else $tablaExist.html('<tr><td colspan="9" class="text-center text-danger">No se pudo cargar.</td></tr>');
      })
      .fail(function () {
        $tablaExist.html('<tr><td colspan="9" class="text-center text-danger">Error al consultar el servidor.</td></tr>');
      });
  }

  /*---------- KARDEX ----------*/

  function pintarKardex(r) {
    var filas = r.datos || [];

    if (!filas.length) {
      $tablaKardex.html('<tr><td colspan="9" class="text-center text-muted">' +
        'No hay movimientos registrados con esos criterios.</td></tr>');
    } else {
      var html = '';
      for (var i = 0; i < filas.length; i++) {
        var m = filas[i];
        var clase = ETIQUETAS_TIPO[m.tipo] || 'label-default';
        var ref = m.referencia_tipo
          ? ' <small class="text-muted">(' + escapar(m.referencia_tipo) +
            (m.referencia_id ? ' #' + m.referencia_id : '') + ')</small>'
          : '';

        html += '<tr>' +
          '<td>' + escapar(String(m.fecha).substring(0, 16)) + '</td>' +
          '<td>' + escapar(m.codigo) + '</td>' +
          '<td>' + escapar(m.producto) + '</td>' +
          '<td><span class="label ' + clase + '">' + escapar(m.tipo) + '</span>' + ref + '</td>' +
          '<td class="text-right">' + cantidadTexto(m.cantidad) + '</td>' +
          '<td class="text-right">' + cantidadTexto(m.stock_anterior) + '</td>' +
          '<td class="text-right text-bold">' + cantidadTexto(m.stock_posterior) + '</td>' +
          '<td>' + escapar(m.detalle || '—') + '</td>' +
          '<td>' + escapar(m.usuario) + '</td>' +
          '</tr>';
      }
      $tablaKardex.html(html);
    }

    kardex.pagina = r.pagina || 1;
    pintarPaginacion($('#paginacionKardex'), r.pagina || 1, r.paginas || 1, 'kardex');

    var desde = r.total ? ((kardex.pagina - 1) * kardex.porPagina) + 1 : 0;
    var hasta = Math.min(r.total || 0, desde + filas.length - 1);
    $('#infoKardex').text('Mostrando ' + desde + ' - ' + hasta + ' de ' + (r.total || 0) + ' movimientos');
  }

  function cargarKardex() {
    kardexCargado = true;
    $tablaKardex.html('<tr><td colspan="9" class="text-center text-muted">Cargando movimientos...</td></tr>');

    post({
      accion: 'kardex',
      busqueda: kardex.busqueda,
      tipo: kardex.tipo,
      fecha_desde: kardex.fecha_desde,
      fecha_hasta: kardex.fecha_hasta,
      pagina: kardex.pagina,
      porPagina: kardex.porPagina
    })
      .done(function (r) {
        if (r && r.ok) pintarKardex(r);
        else $tablaKardex.html('<tr><td colspan="9" class="text-center text-danger">No se pudo cargar.</td></tr>');
      })
      .fail(function () {
        $tablaKardex.html('<tr><td colspan="9" class="text-center text-danger">Error al consultar el servidor.</td></tr>');
      });
  }

  /*---------- FILTROS ----------*/

  $('#btnFiltrarExistencias').on('click', function () {
    existencias.busqueda = $('#filtroBusquedaExistencia').val();
    existencias.id_categoria = $('#filtroCategoriaExistencia').val();
    existencias.alerta = $('#filtroAlertaExistencia').val();
    existencias.pagina = 1;
    cargarExistencias();
  });

  $('#filtroBusquedaExistencia').on('keypress', function (e) {
    if (e.which === 13) { e.preventDefault(); $('#btnFiltrarExistencias').click(); }
  });

  $('#btnFiltrarKardex').on('click', function () {
    kardex.busqueda = $('#filtroBusquedaKardex').val();
    kardex.tipo = $('#filtroTipoKardex').val();
    kardex.fecha_desde = $('#filtroDesdeKardex').val();
    kardex.fecha_hasta = $('#filtroHastaKardex').val();
    kardex.pagina = 1;
    cargarKardex();
  });

  $('#filtroBusquedaKardex').on('keypress', function (e) {
    if (e.which === 13) { e.preventDefault(); $('#btnFiltrarKardex').click(); }
  });

  $('#btnLimpiarKardex').on('click', function () {
    $('#filtroBusquedaKardex, #filtroDesdeKardex, #filtroHastaKardex').val('');
    $('#filtroTipoKardex').val('');
    kardex.busqueda = ''; kardex.tipo = '';
    kardex.fecha_desde = ''; kardex.fecha_hasta = '';
    kardex.pagina = 1;
    cargarKardex();
  });

  $(document).on('click', '.pagination a[data-contexto]', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    var contexto = $(this).data('contexto');
    if (!p) return;

    if (contexto === 'existencias') {
      if (p === existencias.pagina) return;
      existencias.pagina = p;
      cargarExistencias();
    } else {
      if (p === kardex.pagina) return;
      kardex.pagina = p;
      cargarKardex();
    }
  });

  $('a[href="#tabKardex"]').on('shown.bs.tab', function () {
    if (!kardexCargado) cargarKardex();
  });

  /*---------- MOVIMIENTOS DE UN PRODUCTO ----------*/

  $(document).on('click', '.btnVerMovimientos', function () {
    var id = parseInt($(this).data('id'), 10);

    post({ accion: 'movimientosProducto', id: id })
      .done(function (r) {
        if (!r || !r.ok) { alertaError((r && r.msg) || 'No se pudieron cargar los movimientos.'); return; }

        var p = r.producto;
        var filas = r.movimientos || [];
        var html = '<p><strong>' + escapar(p.nombre) + '</strong> (' + escapar(p.codigo) + ') · ' +
          'Stock actual: <span class="text-bold">' + cantidadTexto(p.stock) + '</span></p>';

        if (!filas.length) {
          html += '<p class="text-muted">Este producto no tiene movimientos registrados.</p>';
        } else {
          html += '<div class="table-responsive"><table class="table table-bordered table-condensed">' +
            '<thead><tr><th>Fecha</th><th>Tipo</th><th class="text-right">Cant.</th>' +
            '<th class="text-right">Ant.</th><th class="text-right">Post.</th><th>Detalle</th></tr></thead><tbody>';
          for (var i = 0; i < filas.length; i++) {
            var m = filas[i];
            html += '<tr><td>' + escapar(String(m.fecha).substring(0, 16)) + '</td>' +
              '<td><span class="label ' + (ETIQUETAS_TIPO[m.tipo] || 'label-default') + '">' + escapar(m.tipo) + '</span></td>' +
              '<td class="text-right">' + cantidadTexto(m.cantidad) + '</td>' +
              '<td class="text-right">' + cantidadTexto(m.stock_anterior) + '</td>' +
              '<td class="text-right">' + cantidadTexto(m.stock_posterior) + '</td>' +
              '<td>' + escapar(m.detalle || '—') + '</td></tr>';
          }
          html += '</tbody></table></div>';
        }

        $('#cuerpoMovimientosProducto').html(html);
        $('#modalProductoMovimientos').modal('show');
      })
      .fail(function (xhr) { alertaError(respuesta(xhr).msg || 'Error de conexion.'); });
  });

  /*---------- AJUSTE ----------*/

  function limpiarErroresAjuste() {
    $('#formAjuste').find('.help-block[data-error]').text('');
    $('#avisoAjuste').hide();
  }

  function seleccionarProducto(p) {
    $('#ajusteProductoId').val(p.id);
    $('#ajusteProductoInfo').html(
      '<span class="label label-info">' + escapar(p.codigo) + '</span> <strong>' +
      escapar(p.nombre) + '</strong> · stock actual: <strong>' + cantidadTexto(p.stock) + '</strong>');
    $('#resultadosAjuste').hide().empty();
    $('#buscarProductoAjuste').val('');
    $('#ajusteCantidad').focus();
  }

  function buscarProductoAjuste() {
    var texto = $('#buscarProductoAjuste').val();
    if (!texto) { $('#resultadosAjuste').hide().empty(); return; }

    $.ajax({
      url: 'ajax/productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'buscarPOS', busqueda: texto, limite: 10 }
    })
      .done(function (r) {
        var $box = $('#resultadosAjuste').empty();
        var productos = (r && r.ok && r.productos) || [];

        if (!productos.length) {
          $box.html('<span class="list-group-item text-muted">Sin coincidencias.</span>').show();
          return;
        }
        for (var i = 0; i < productos.length; i++) {
          var p = productos[i];
          $box.append('<button type="button" class="list-group-item btnElegirProductoAjuste" ' +
            'data-id="' + p.id + '" data-codigo="' + escapar(p.codigo) + '" ' +
            'data-nombre="' + escapar(p.nombre) + '" data-stock="' + cantidadTexto(p.stock) + '">' +
            '<strong>' + escapar(p.nombre) + '</strong> <small class="text-muted">' +
            escapar(p.codigo) + '</small> <span class="pull-right">stock ' +
            cantidadTexto(p.stock) + '</span></button>');
        }
        $box.show();
      })
      .fail(function () { $('#resultadosAjuste').hide(); });
  }

  $('#btnNuevoAjuste').on('click', function () {
    limpiarErroresAjuste();
    $('#formAjuste')[0].reset();
    $('#ajusteProductoId').val(0);
    $('#ajusteProductoInfo').html('');
    $('#resultadosAjuste').hide().empty();
    $('#modalAjuste').modal('show');
    setTimeout(function () { $('#buscarProductoAjuste').focus(); }, 400);
  });

  $(document).on('click', '.btnAjustar', function () {
    limpiarErroresAjuste();
    $('#formAjuste')[0].reset();
    $('#ajusteProductoId').val(parseInt($(this).data('id'), 10));
    $('#ajusteProductoInfo').html('<span class="label label-info">ID ' + $(this).data('id') +
      '</span> <strong>' + escapar($(this).data('nombre')) +
      '</strong> · stock actual: <strong>' + escapar($(this).data('stock')) + '</strong>');
    $('#modalAjuste').modal('show');
    setTimeout(function () { $('#ajusteCantidad').focus(); }, 400);
  });

  $('#buscarProductoAjuste').on('keypress', function (e) {
    if (e.which === 13) { e.preventDefault(); buscarProductoAjuste(); }
  }).on('input', function () {
    if ($(this).val()) buscarProductoAjuste();
    else $('#resultadosAjuste').hide();
  });

  $(document).on('click', '.btnElegirProductoAjuste', function () {
    seleccionarProducto({
      id: parseInt($(this).data('id'), 10),
      codigo: $(this).data('codigo'),
      nombre: $(this).data('nombre'),
      stock: $(this).data('stock')
    });
  });

  $('#formAjuste').on('submit', function (e) {
    e.preventDefault();
    limpiarErroresAjuste();

    var idProducto = parseInt($('#ajusteProductoId').val(), 10);
    if (!idProducto) {
      $('#formAjuste').find('.help-block[data-error="id_producto"]').text('Selecciona el producto.');
      return;
    }

    var $btn = $('#btnGuardarAjuste').prop('disabled', true).text('Registrando...');

    post({
      accion: 'ajustar',
      id_producto: idProducto,
      cantidad: $('#ajusteCantidad').val(),
      motivo: $('#ajusteMotivo').val()
    })
      .done(function (r) {
        if (r && r.ok) {
          $('#modalAjuste').modal('hide');
          alertaExito(r.msg || 'Ajuste registrado.', 1600);
          cargarExistencias();
          cargarResumen();
          if (kardexCargado) cargarKardex();
        } else {
          var errores = (r && r.errores) || {};
          $.each(errores, function (campo, mensaje) {
            $('#formAjuste').find('.help-block[data-error="' + campo + '"]').text(mensaje);
          });
          alertaError((r && r.msg) || 'No se pudo registrar el ajuste.');
        }
      })
      .fail(function (xhr) {
        var rr = respuesta(xhr);
        var errores = rr.errores || {};
        $.each(errores, function (campo, mensaje) {
          $('#formAjuste').find('.help-block[data-error="' + campo + '"]').text(mensaje);
        });
        alertaError(rr.msg || 'Error de conexion con el servidor.');
      })
      .always(function () {
        $btn.prop('disabled', false).text('Registrar ajuste');
      });
  });

  /*---------- INICIO ----------*/

  cargarExistencias();
  cargarResumen();
})();
