/*=============================================
MODULO: REPORTES
=============================================*/
(function () {
  'use strict';

  var $sel = $('#selReporte');
  if (!$sel.length) return;

  function respuesta(xhrOuR) {
    var r = xhrOuR;
    if (xhrOuR && xhrOuR.responseJSON) r = xhrOuR.responseJSON;
    if (!r) r = {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function escapar(texto) {
    return String(texto === null || texto === undefined ? '' : texto)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function miles(numero, decimales) {
    var partes = Number(numero || 0).toFixed(decimales).split('.');
    partes[0] = partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return partes.join('.');
  }

  var TIPOS_COMPROBANTE = {
    '1': 'Factura', '2': 'Boleta', '3': 'Nota de venta',
    '4': 'Nota de crédito', '5': 'Nota de débito'
  };

  function pintarCelda(valor, tipo) {
    switch (tipo) {
      case 'dinero':
        return '<td class="text-right">S/ ' + miles(valor, 2) + '</td>';
      case 'entero':
        return '<td class="text-right">' + miles(valor, 0) + '</td>';
      case 'decimal':
        return '<td class="text-right">' + miles(valor, 3) + '</td>';
      case 'booleanoEfectivo':
        return parseInt(valor, 10) === 1
          ? '<td><span class="label label-success">Efectivo</span></td>'
          : '<td><span class="label label-info">Digital</span></td>';
      case 'estadoVenta':
        if (valor === 'CONFIRMADA') return '<td><span class="label label-success">Confirmada</span></td>';
        if (valor === 'ANULADA') return '<td><span class="label label-danger">Anulada</span></td>';
        return '<td><span class="label label-default">' + escapar(valor) + '</span></td>';
      case 'estadoCaja':
        if (valor === 'ABIERTA') return '<td><span class="label label-warning">Abierta</span></td>';
        if (valor === 'CERRADA') return '<td><span class="label label-success">Cerrada</span></td>';
        return '<td><span class="label label-default">' + escapar(valor) + '</span></td>';
      case 'estadoComprobante':
        if (valor === 'ACEPTADO') return '<td><span class="label label-success">Aceptado</span></td>';
        if (valor === 'PENDIENTE') return '<td><span class="label label-warning">Pendiente</span></td>';
        if (valor === 'RECHAZADO' || valor === 'RECHAZADA') return '<td><span class="label label-danger">Rechazado</span></td>';
        if (valor === 'ANULADO') return '<td><span class="label label-default">Anulado</span></td>';
        return '<td><span class="label label-info">' + escapar(valor) + '</span></td>';
      case 'tipoComprobante':
        return '<td>' + escapar(TIPOS_COMPROBANTE[String(valor)] || valor) + '</td>';
      case 'tipoMovimiento':
        if (valor === 'INGRESO') return '<td><span class="label label-success">Ingreso</span></td>';
        if (valor === 'EGRESO') return '<td><span class="label label-danger">Egreso</span></td>';
        return '<td>' + escapar(valor) + '</td>';
      default:
        return '<td>' + escapar(valor) + '</td>';
    }
  }

  function aplicarFiltros() {
    var $opt = $sel.find('option:selected');
    var conFechas = $opt.data('fechas') === 1 || $opt.data('fechas') === '1';
    var filtros = [];
    try { filtros = JSON.parse($opt.data('filtros') || '[]'); } catch (e) { filtros = []; }

    $('#grupoFechaDesde, #grupoFechaHasta').toggle(conFechas);
    $('#grupoUsuario').toggle(conFechas && filtros.indexOf('usuario') !== -1);
    $('#grupoProveedor').toggle(conFechas && filtros.indexOf('proveedor') !== -1);
  }

  function pintarResumen(r) {
    if (!r) return;
    $('#kpiVentas').text(miles(r.ventas, 0));
    $('#kpiTotal').text('S/ ' + miles(r.total, 2));
    $('#kpiTicket').text('S/ ' + miles(r.ticket_promedio, 2));
    $('#kpiIgv').text('S/ ' + miles(r.igv, 2));
    $('#kpiUtilidad').text('S/ ' + miles(r.utilidad, 2));
    $('#kpiAnuladas').text(miles(r.anuladas, 0));
  }

  function pintarResultado(datos) {
    var columnas = datos.columnas || [];
    var filas = datos.filas || [];
    var totales = datos.totales || {};
    var claves = Object.keys(columnas);

    $('#tituloResultado').text(datos.titulo || 'Resultados');
    $('#infoReporte').text(filas.length + ' registro(s)');

    if (!filas.length) {
      $('#tablaReporte').hide();
      $('#estadoReporte').text('Sin resultados para los filtros seleccionados.').show();
      $('#btnImprimir').prop('disabled', true);
      return;
    }

    var htmlHead = '<tr>';
    claves.forEach(function (clave) {
      htmlHead += '<th>' + escapar(columnas[clave].label) + '</th>';
    });
    htmlHead += '</tr>';

    var htmlBody = '';
    filas.forEach(function (fila) {
      htmlBody += '<tr>';
      claves.forEach(function (clave) {
        htmlBody += pintarCelda(fila[clave], columnas[clave].tipo);
      });
      htmlBody += '</tr>';
    });

    var htmlFoot = '';
    if (Object.keys(totales).length) {
      htmlFoot = '<tr class="active">';
      claves.forEach(function (clave) {
        if (totales[clave] !== undefined) {
          htmlFoot += '<th class="text-right">S/ ' + totales[clave] + '</th>';
        } else {
          htmlFoot += '<th></th>';
        }
      });
      htmlFoot += '</tr>';
    }

    $('#theadReporte').html(htmlHead);
    $('#tbodyReporte').html(htmlBody);
    $('#tfootReporte').html(htmlFoot);
    $('#estadoReporte').hide();
    $('#tablaReporte').show();
    $('#btnImprimir').prop('disabled', false);
  }

  function ejecutar() {
    var $opt = $sel.find('option:selected');
    var conFechas = $opt.data('fechas') === 1 || $opt.data('fechas') === '1';

    $('#estadoReporte').text('Generando reporte...').show();
    $('#tablaReporte').hide();
    $('#btnGenerar').prop('disabled', true);

    var datos = {
      accion: 'ejecutar',
      reporte: $sel.val()
    };
    if (conFechas) {
      datos.fecha_desde = $('#fechaDesde').val();
      datos.fecha_hasta = $('#fechaHasta').val();
    }
    if ($('#grupoUsuario').is(':visible') && $('#selUsuario').val()) {
      datos.id_usuario = $('#selUsuario').val();
    }
    if ($('#grupoProveedor').is(':visible') && $('#selProveedor').val()) {
      datos.id_proveedor = $('#selProveedor').val();
    }

    $.ajax({
      url: 'ajax/reportes.ajax.php',
      method: 'POST',
      data: datos,
      dataType: 'json'
    }).done(function (r) {
      if (!r || !r.ok) {
        $('#estadoReporte').text((r && r.msg) || 'No se pudo generar el reporte.').show();
        alertaError((r && r.msg) || 'No se pudo generar el reporte.');
        return;
      }
      pintarResultado(r);
      if ($('#kpisReportes').length) {
        $.ajax({
          url: 'ajax/reportes.ajax.php',
          method: 'POST',
          data: {
            accion: 'resumen',
            fecha_desde: datos.fecha_desde,
            fecha_hasta: datos.fecha_hasta,
            id_usuario: datos.id_usuario
          },
          dataType: 'json'
        }).done(function (rs) {
          if (rs && rs.ok) pintarResumen(rs.resumen);
        });
      }
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      $('#estadoReporte').text(r.msg || 'Error de conexion con el servidor.').show();
      alertaError(r.msg || 'Error de conexion con el servidor.');
    }).always(function () {
      $('#btnGenerar').prop('disabled', false);
    });
  }

  $sel.on('change', aplicarFiltros);
  $('#btnGenerar').on('click', ejecutar);
  $('#btnImprimir').on('click', function () { window.print(); });

  aplicarFiltros();
  ejecutar();
})();
