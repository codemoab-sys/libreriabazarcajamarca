/*=============================================
MODULO: CAJA
=============================================*/
(function () {
  'use strict';

  var $panelAbierta = $('#panelConApertura');
  if (!$panelAbierta.length) return;

  var $panelCerrada = $('#panelSinApertura');
  var temporizador = null;

  var movimientos = {
    id_apertura: 0,
    tipo: '',
    metodo: 0,
    pagina: 1,
    porPagina: 25
  };

  function escapar(texto) {
    return String(texto === null || texto === undefined ? '' : texto)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function soles(valor) {
    return 'S/ ' + Number(valor || 0).toFixed(2);
  }

  function respuesta(xhrOuR) {
    var r = xhrOuR;
    if (xhrOuR && xhrOuR.responseJSON) r = xhrOuR.responseJSON;
    if (!r) r = {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/caja.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  /* ---------- PAGINACION ---------- */

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginacionMovimientos').empty();
    if (totalPaginas <= 1) return;

    function item(pagina, texto, activo, deshabilitado) {
      return '<li class="' + (activo ? ' active' : '') + (deshabilitado ? ' disabled' : '') + '">' +
        '<a href="#" data-pagina="' + pagina + '">' + texto + '</a></li>';
    }

    $ul.append(item(Math.max(1, movimientos.pagina - 1), '&laquo;', false, movimientos.pagina <= 1));

    var inicio = Math.max(1, movimientos.pagina - 2);
    var fin = Math.min(totalPaginas, inicio + 4);
    inicio = Math.max(1, fin - 4);
    for (var i = inicio; i <= fin; i++) {
      $ul.append(item(i, String(i), i === movimientos.pagina, false));
    }
    $ul.append(item(Math.min(totalPaginas, movimientos.pagina + 1), '&raquo;',
      false, movimientos.pagina >= totalPaginas));
  }

  var ETIQUETAS = { VENTA: 'Venta', INGRESO: 'Ingreso', EGRESO: 'Egreso' };

  function pintarMovimientos(r) {
    var $tbody = $('#tablaMovimientosCaja');
    var filas = r.datos || [];

    if (!filas.length) {
      $tbody.html('<tr><td colspan="7" class="text-center text-muted">No hay movimientos registrados en este turno.</td></tr>');
    } else {
      var html = '';
      for (var i = 0; i < filas.length; i++) {
        var m = filas[i];
        var clase = m.tipo === 'EGRESO' ? 'label-danger' : (m.tipo === 'VENTA' ? 'label-success' : 'label-info');
        html += '<tr>' +
          '<td>' + escapar(String(m.fecha).replace('T', ' ').substring(0, 16)) + '</td>' +
          '<td><span class="label ' + clase + '">' + escapar(ETIQUETAS[m.tipo] || m.tipo) + '</span></td>' +
          '<td>' + escapar(m.descripcion || '—') + '</td>' +
          '<td>' + escapar(m.metodo_pago || 'Sin método') + '</td>' +
          '<td class="text-center">' + (Number(m.es_efectivo) === 1
            ? '<i class="fa fa-check text-green"></i>' : '<i class="fa fa-minus text-muted"></i>') + '</td>' +
          '<td class="text-right">' + (m.tipo === 'EGRESO' ? '-' : '') + soles(m.monto) + '</td>' +
          '<td>' + escapar(m.usuario || '—') + '</td>' +
          '</tr>';
      }
      $tbody.html(html);
    }

    movimientos.pagina = r.pagina || 1;
    pintarPaginacion(r.paginas || 1);

    var total = r.total || 0;
    if (!total) {
      $('#infoMovimientos').text('Sin movimientos en este turno');
    } else {
      var desde = ((movimientos.pagina - 1) * movimientos.porPagina) + 1;
      var hasta = Math.min(total, desde + filas.length - 1);
      $('#infoMovimientos').text('Mostrando ' + desde + ' - ' + hasta + ' de ' + total + ' movimientos');
    }
  }

  function cargarMovimientos() {
    if (!movimientos.id_apertura) return;
    post({
      accion: 'listarMovimientos',
      id_apertura: movimientos.id_apertura,
      tipo: movimientos.tipo,
      id_metodo_pago: movimientos.metodo,
      pagina: movimientos.pagina,
      porPagina: movimientos.porPagina
    }).done(function (r) {
      if (r && r.ok) pintarMovimientos(r);
    }).fail(function () {
      $('#tablaMovimientosCaja').html(
        '<tr><td colspan="7" class="text-center text-danger">No se pudieron cargar los movimientos.</td></tr>');
    });
  }

  function cargarHistorial() {
    post({ accion: 'listarAperturas', pagina: 1, porPagina: 15 })
      .done(function (r) {
        var $tbody = $('#tablaHistorialCaja');
        if (!r || !r.ok) {
          $tbody.html('<tr><td colspan="10" class="text-center text-danger">No se pudo cargar el historial.</td></tr>');
          return;
        }
        var filas = r.datos || [];
        if (!filas.length) {
          $tbody.html('<tr><td colspan="10" class="text-center text-muted">Todavía no hay cierres registrados.</td></tr>');
          return;
        }
        var html = '';
        for (var i = 0; i < filas.length; i++) {
          var a = filas[i];
          var dif = Number(a.diferencia || 0);
          html += '<tr>' +
            '<td>' + a.id + '</td>' +
            '<td>' + escapar(String(a.fecha_apertura).substring(0, 16)) + '</td>' +
            '<td>' + (a.fecha_cierre ? escapar(String(a.fecha_cierre).substring(0, 16)) : '—') + '</td>' +
            '<td>' + escapar(a.responsable_cierre || a.responsable || '—') + '</td>' +
            '<td>' + escapar(a.numero_referencia || '—') + '</td>' +
            '<td class="text-right">' + soles(a.monto_inicial) + '</td>' +
            '<td class="text-right">' + (a.monto_esperado === null ? '—' : soles(a.monto_esperado)) + '</td>' +
            '<td class="text-right">' + (a.monto_contado === null ? '—' : soles(a.monto_contado)) + '</td>' +
            '<td class="text-right">' + (a.diferencia === null ? '—'
              : '<span class="label ' + (dif === 0 ? 'label-success' : (dif > 0 ? 'label-info' : 'label-danger')) + '">' +
                (dif > 0 ? '+' : '') + dif.toFixed(2) + '</span>') + '</td>' +
            '<td class="text-center">' +
              '<button type="button" class="btn btn-xs btn-info btnVerDetalleCaja" data-id="' + a.id + '" ' +
                'title="Ver el detalle completo de esta caja">' +
                '<i class="fa fa-search"></i> Ver detalle</button>' +
            '</td>' +
            '</tr>';
        }
        $tbody.html(html);
      })
      .fail(function () {
        $('#tablaHistorialCaja').html(
          '<tr><td colspan="10" class="text-center text-danger">No se pudo cargar el historial.</td></tr>');
      });
  }

  /* ---------- DETALLE DE UNA CAJA ---------- */

  function htmlMetodosDetalle(filas, vacio) {
    filas = filas || [];
    if (!filas.length) {
      return '<tr><td colspan="5" class="text-center text-muted">' +
        escapar(vacio || 'Sin movimientos.') + '</td></tr>';
    }
    var html = '';
    for (var i = 0; i < filas.length; i++) {
      var m = filas[i];
      var clase = Number(m.es_efectivo) === 1 ? 'label-success' : 'label-info';
      html += '<tr>' +
        '<td><span class="label ' + clase + '">' + escapar(m.metodo || 'Sin metodo') + '</span></td>' +
        '<td class="text-right">' + soles(m.ventas) + '</td>' +
        '<td class="text-right">' + soles(m.ingresos) + '</td>' +
        '<td class="text-right">' + soles(m.egresos) + '</td>' +
        '<td class="text-right text-bold">' + soles(m.total) + '</td>' +
        '</tr>';
    }
    return html;
  }

  function htmlMovimientosDetalle(filas) {
    filas = filas || [];
    if (!filas.length) {
      return '<tr><td colspan="5" class="text-center text-muted">Sin movimientos registrados.</td></tr>';
    }
    var html = '';
    for (var i = 0; i < filas.length; i++) {
      var m = filas[i];
      var clase = m.tipo === 'EGRESO' ? 'label-danger' : (m.tipo === 'VENTA' ? 'label-success' : 'label-info');
      html += '<tr>' +
        '<td>' + escapar(String(m.fecha).replace('T', ' ').substring(0, 16)) + '</td>' +
        '<td><span class="label ' + clase + '">' + escapar(ETIQUETAS[m.tipo] || m.tipo) + '</span></td>' +
        '<td>' + escapar(m.descripcion || '—') + '</td>' +
        '<td>' + escapar(m.metodo_pago || 'Sin método') + '</td>' +
        '<td class="text-right">' + (m.tipo === 'EGRESO' ? '-' : '') + soles(m.monto) + '</td>' +
        '</tr>';
    }
    return html;
  }

  function pintarDetalleCaja(r) {
    var a = r.apertura || {};
    var s = r.resumen || {};
    var dif = Number(a.diferencia || 0);
    var sinValor = function (v) { return v === null || v === undefined; };

    $('#detFechaApertura').text(a.fecha_apertura
      ? String(a.fecha_apertura).replace('T', ' ').substring(0, 16) : '—');
    $('#detResponsableApertura').text(a.responsable || '—');
    $('#detMontoInicial').text(soles(a.monto_inicial));
    $('#detReferencia').text(a.numero_referencia || '—');
    $('#detEstado').html('<span class="label ' +
      (a.estado === 'ABIERTA' ? 'label-info' : 'label-success') + '">' + escapar(a.estado || '—') + '</span>');

    $('#detFechaCierre').text(a.fecha_cierre
      ? String(a.fecha_cierre).replace('T', ' ').substring(0, 16) : '—');
    $('#detResponsableCierre').text(a.responsable_cierre || '—');
    $('#detEsperado').text(sinValor(a.monto_esperado) ? '—' : soles(a.monto_esperado));
    $('#detContado').text(sinValor(a.monto_contado) ? '—' : soles(a.monto_contado));
    $('#detDiferencia').html(sinValor(a.diferencia) ? '—'
      : '<span class="label ' + (dif === 0 ? 'label-success' : (dif > 0 ? 'label-info' : 'label-danger')) + '">' +
        (dif > 0 ? '+' : '') + dif.toFixed(2) + '</span>');
    $('#detObservaciones').text(a.observaciones || '—');

    $('#detVentas').text(soles(s.ventas));
    $('#detIngresos').text(soles(s.ingresos));
    $('#detEgresos').text(soles(s.egresos));

    $('#tablaMetodosDetalle').html(htmlMetodosDetalle(s.por_metodo));

    var movs = r.movimientos || [];
    var total = Number(r.total_movimientos || 0);
    $('#tablaMovimientosDetalle').html(htmlMovimientosDetalle(movs));
    $('#detInfoMovimientos').text('(' + total + ' en total' +
      (movs.length < total ? ', mostrando los últimos ' + movs.length : '') + ')');

    $('#detalleCajaContenido').show();
  }

  $(document).on('click', '.btnVerDetalleCaja', function () {
    var id = parseInt($(this).data('id'), 10);
    if (!id) return;

    $('#tituloDetalleCaja').text('Detalle de caja #' + id);
    $('#detalleCajaCargando').show();
    $('#detalleCajaError').hide().text('');
    $('#detalleCajaContenido').hide();
    $('#modalDetalleCaja').modal('show');

    post({ accion: 'detalleApertura', id_apertura: id })
      .done(function (r) {
        $('#detalleCajaCargando').hide();
        if (!r || !r.ok) {
          $('#detalleCajaError').text((r && r.msg) || 'No se pudo cargar el detalle.').show();
          return;
        }
        pintarDetalleCaja(r);
      })
      .fail(function (xhr) {
        $('#detalleCajaCargando').hide();
        $('#detalleCajaError').text(respuesta(xhr).msg || 'No se pudo cargar el detalle.').show();
      });
  });

  /* ---------- ESTADO GENERAL ---------- */

  function pintarMetodos(filas) {
    var $tbody = $('#tablaMetodosCaja');
    if (!$tbody.length) return;

    filas = filas || [];
    if (!filas.length) {
      $tbody.html('<tr><td colspan="5" class="text-center text-muted">Sin movimientos en este turno.</td></tr>');
      return;
    }

    var html = '';
    for (var i = 0; i < filas.length; i++) {
      var m = filas[i];
      var clase = Number(m.es_efectivo) === 1 ? 'label-success' : 'label-info';
      html += '<tr>' +
        '<td><span class="label ' + clase + '">' + escapar(m.metodo || 'Sin metodo') + '</span></td>' +
        '<td class="text-right">' + soles(m.ventas) + '</td>' +
        '<td class="text-right">' + soles(m.ingresos) + '</td>' +
        '<td class="text-right">' + soles(m.egresos) + '</td>' +
        '<td class="text-right text-bold">' + soles(m.total) + '</td>' +
        '</tr>';
    }
    $tbody.html(html);
  }

  function pintarEstado(r) {
    var abierta = !!r.abierta;

    $panelCerrada.toggle(!abierta);
    $panelAbierta.toggle(abierta);

    if (!abierta) {
      movimientos.id_apertura = 0;
      return;
    }

    var a = r.apertura || {};
    var s = r.resumen || {};

    movimientos.id_apertura = parseInt(a.id, 10) || 0;

    $('#infoApertura').text('Apertura #' + a.id + ' · ' +
      String(a.fecha_apertura).substring(0, 16) + ' · ' + (a.responsable || ''));

    $('#kpiEfectivoEsperado').text(soles(s.efectivo_esperado));
    $('#kpiVentas').text(soles(s.ventas));
    $('#kpiIngresos').text(soles(s.ingresos));
    $('#kpiEgresos').text(soles(s.egresos));
    $('#textoMontoInicial').text(soles(s.monto_inicial));
    $('#textoEfectivoEsperado').text(soles(s.efectivo_esperado));
    $('#textoOperaciones').text(String(s.operaciones || 0));
    $('#esperadoCierreModal').text(soles(s.efectivo_esperado));

    pintarMetodos(s.por_metodo);

    cargarMovimientos();
  }

  function cargarEstado(silencioso) {
    var p = post({ accion: 'estado' });
    p.done(function (r) {
      if (r && r.ok) pintarEstado(r);
    }).fail(function (xhr) {
      if (!silencioso) alertaError(respuesta(xhr).msg || 'No se pudo consultar la caja.');
    });
    return p;
  }

  /* ---------- ABRIR ---------- */

  $('#formAbrirCaja').on('submit', function (e) {
    e.preventDefault();
    var btn = $('#btnAbrirCaja').prop('disabled', true).text('Abriendo...');

    post({
      accion: 'abrir',
      monto_inicial: $('#montoInicialCaja').val(),
      id_vendedor: $('#vendedorCaja').val(),
      numero_referencia: $('#referenciaCaja').val()
    })
      .done(function (r) {
        if (r && r.ok) {
          alertaExito(r.msg || 'Caja abierta', 1200).then(function () { cargarEstado(); });
        } else {
          alertaError((r && r.msg) || 'No se pudo abrir la caja');
        }
      })
      .fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
      })
      .always(function () {
        btn.prop('disabled', false).html('<i class="fa fa-unlock-alt"></i> Abrir caja');
      });
  });

  /* ---------- MOVIMIENTO ---------- */

  $('#formMovimientoCaja').on('submit', function (e) {
    e.preventDefault();
    var btn = $('#btnMovimiento').prop('disabled', true).text('Registrando...');

    post({
      accion: 'registrarMovimiento',
      tipo: $('#tipoMovimiento').val(),
      monto: $('#montoMovimiento').val(),
      id_metodo_pago: $('#metodoMovimiento').val(),
      descripcion: $('#descripcionMovimiento').val()
    })
      .done(function (r) {
        if (r && r.ok) {
          $('#montoMovimiento').val('');
          $('#descripcionMovimiento').val('');
          alertaExito(r.msg || 'Registrado', 1200).then(function () { cargarEstado(); });
        } else {
          alertaError((r && r.msg) || 'No se pudo registrar el movimiento');
        }
      })
      .fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
      })
      .always(function () {
        btn.prop('disabled', false).text('Registrar');
      });
  });

  /* ---------- CERRAR ---------- */

  $('#btnCerrarCaja').on('click', function () {
    $('#contadoCierre').val('');
    $('#formCerrarCaja')[0].reset();
    $('#avisoDiferencia').hide();
    $('#modalCerrarCaja').modal('show');
    setTimeout(function () { $('#contadoCierre').focus(); }, 400);
  });

  $('#contadoCierre').on('input', function () {
    var esperado = parseFloat(String($('#esperadoCierreModal').text()).replace(/[^\d.\-]/g, '')) || 0;
    var contado = parseFloat($(this).val());
    if (isNaN(contado)) {
      $('#avisoDiferencia').hide();
      return;
    }
    var dif = Math.round((contado - esperado) * 100) / 100;
    var texto = dif === 0
      ? 'Cuadra perfectamente con el efectivo esperado.'
      : (dif > 0
        ? 'Sobrante de ' + soles(dif) + ' respecto al esperado.'
        : 'Faltante de ' + soles(Math.abs(dif)) + ' respecto al esperado.');
    $('#avisoDiferencia').removeClass('alert-info alert-success alert-danger')
      .addClass(dif === 0 ? 'alert-success' : (dif > 0 ? 'alert-info' : 'alert-danger'))
      .text(texto).show();
  });

  $('#formCerrarCaja').on('submit', function (e) {
    e.preventDefault();
    var btn = $('#btnConfirmarCierre').prop('disabled', true).text('Cerrando...');

    post({
      accion: 'cerrar',
      monto_contado: $('#contadoCierre').val(),
      observaciones: $($('#formCerrarCaja').find('[name="observaciones"]')).val()
    })
      .done(function (r) {
        if (r && r.ok) {
          $('#modalCerrarCaja').modal('hide');
          var c = r.cierre || {};
          var msg = (r.msg || 'Caja cerrada') +
            ' Esperado: ' + soles(c.esperado) +
            ' · Contado: ' + soles(c.contado) +
            ' · Diferencia: ' + (c.diferencia > 0 ? '+' : '') + soles(c.diferencia);
          alerta('Caja cerrada', 'success').then(function () {
            cargarEstado();
            cargarHistorial();
          });
          if (console && console.log) console.log(msg);
        } else {
          alertaError((r && r.msg) || 'No se pudo cerrar la caja');
        }
      })
      .fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
      })
      .always(function () {
        btn.prop('disabled', false).text('Cerrar caja');
      });
  });

  /* ---------- FILTROS DE MOVIMIENTOS ---------- */

  $('#filtroTipoMovimiento').on('change', function () {
    movimientos.tipo = $(this).val();
    movimientos.pagina = 1;
    cargarMovimientos();
  });

  $('#filtroMetodoMovimiento').on('change', function () {
    movimientos.metodo = parseInt($(this).val(), 10) || 0;
    movimientos.pagina = 1;
    cargarMovimientos();
  });

  $(document).on('click', '#paginacionMovimientos a', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    if (!p || p === movimientos.pagina) return;
    movimientos.pagina = p;
    cargarMovimientos();
  });

  /* ---------- INICIO ---------- */

  cargarEstado(true);
  cargarHistorial();
})();
