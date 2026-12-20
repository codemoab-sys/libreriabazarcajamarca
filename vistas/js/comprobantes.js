/*=============================================
MODULO: COMPROBANTES ELECTRONICOS
==============================================*/
(function () {
  'use strict';

  if (!document.getElementById('tabPendientes')) return;

  function respuesta(xhrOrR) {
    var r = xhrOrR;
    if (xhrOrR && xhrOrR.responseJSON) r = xhrOrR.responseJSON;
    if (!r) r = {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function esc(t) {
    return String(t === null || t === undefined ? '' : t)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/comprobantes.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  /*---------- EMITIR / REEMITIR ----------*/

  $(document).on('click', '.btnEmitir', function () {
    var $btn = $(this);
    var idVenta = $btn.data('id-venta');
    var tipo = $btn.data('tipo') || 'AUTO';
    var textoBoton = $btn.html();

    Swal.fire({
      title: 'Emitir comprobante',
      text: 'Se enviara la venta a NubeFact. Si el documento ya fue enviado antes, '
        + 'primero se verificara su estado para no generar un duplicado. Deseas continuar?',
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Emitir',
      cancelButtonText: 'Cancelar'
    }).then(function (res) {
      if (!res.isConfirmed) return;
      $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
      var datos = { accion: 'emitir', id_venta: idVenta };
      if (tipo && tipo !== 'AUTO') datos.tipo = tipo;
      post(datos)
        .done(function (r) {
          if (!r || !r.ok) {
            Swal.fire('Error', (r && r.msg) || 'No se pudo emitir.', 'error');
            return;
          }
          var pendiente = r.estado === 'PENDIENTE';
          Swal.fire(
            pendiente ? 'Pendiente en SUNAT' : 'Emitido',
            r.msg,
            pendiente ? 'warning' : 'success'
          ).then(function () { location.reload(); });
        })
        .fail(function (xhr) {
          var r = respuesta(xhr);
          var pendiente = r.estado === 'PENDIENTE';
          Swal.fire(
            pendiente ? 'Pendiente en SUNAT' : 'Error',
            r.msg || 'Error de conexion.',
            pendiente ? 'warning' : 'error'
          ).then(function () {
            if (pendiente) location.reload();
          });
        })
        .always(function () {
          $btn.prop('disabled', false).html(textoBoton);
        });
    });
  });

  /*---------- CONSULTAR ESTADO ----------*/

  $(document).on('click', '.btnConsultar', function () {
    var $btn = $(this);
    var id = $btn.data('id');
    var textoBoton = $btn.html();

    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
    post({ accion: 'consultar', id: id })
      .done(function (r) {
        if (!r || !r.ok) {
          Swal.fire('Error', (r && r.msg) || 'No se pudo consultar.', 'error');
          return;
        }
        var pendiente = r.estado === 'PENDIENTE';
        Swal.fire(
          pendiente ? 'Pendiente en SUNAT' : 'Consulta',
          r.msg,
          (r.encontrado === false || pendiente) ? 'warning' : 'success'
        )
          .then(function () { location.reload(); });
      })
      .fail(function (xhr) {
        var r = respuesta(xhr);
        Swal.fire('Error', r.msg || 'Error de conexion.', 'error');
      })
      .always(function () {
        $btn.prop('disabled', false).html(textoBoton);
      });
  });

  /*---------- CONSULTAR COMUNICACION DE BAJA ----------*/

  $(document).on('click', '.btnConsultarBaja', function () {
    var $btn = $(this);
    var id = $btn.data('id');
    var textoBoton = $btn.html();

    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
    post({ accion: 'consultarBaja', id: id })
      .done(function (r) {
        if (!r || !r.ok) {
          Swal.fire('Error', (r && r.msg) || 'No se pudo consultar la baja.', 'error');
          return;
        }
        Swal.fire('Comunicacion de baja', r.msg, r.encontrado === false ? 'warning' : 'success')
          .then(function () { location.reload(); });
      })
      .fail(function (xhr) {
        var r = respuesta(xhr);
        Swal.fire('Error', r.msg || 'Error de conexion.', 'error');
      })
      .always(function () {
        $btn.prop('disabled', false).html(textoBoton);
      });
  });

  /*---------- ANULAR (COMUNICACION DE BAJA) ----------*/

  $(document).on('click', '.btnAnular', function () {
    var id = $(this).data('id');
    Swal.fire({
      title: 'Anular comprobante',
      html: 'Se enviara la <strong>comunicacion de baja</strong> a SUNAT. '
        + 'El comprobante solo quedara anulado cuando SUNAT confirme la baja.',
      input: 'text',
      inputLabel: 'Motivo',
      inputPlaceholder: 'Motivo de la anulacion',
      showCancelButton: true,
      confirmButtonText: 'Anular',
      cancelButtonText: 'Cancelar',
      inputValidator: function (v) { if (!v) return 'Indica el motivo.'; }
    }).then(function (res) {
      if (!res.isConfirmed) return;
      post({ accion: 'anular', id: id, motivo: res.value })
        .done(function (r) {
          if (!r || !r.ok) {
            Swal.fire('Anulacion', (r && r.msg) || 'No se pudo anular.', 'warning');
            return;
          }
          Swal.fire('Anulacion', r.msg, 'success').then(function () { location.reload(); });
        })
        .fail(function (xhr) {
          var r = respuesta(xhr);
          Swal.fire('Error', r.msg || 'Error de conexion.', 'error');
        });
    });
  });

  /*---------- DETALLE DEL COMPROBANTE ----------*/

  $(document).on('click', '.btnVerComprobante', function () {
    var id = $(this).data('id');

    $('#tituloComprobante').text('Comprobante ' + id);
    $('#cuerpoComprobante').html('<p class="text-muted">Cargando...</p>');
    $('#modalComprobante').modal('show');

    post({ accion: 'obtener', id: id })
      .done(function (r) {
        if (!r || !r.ok || !r.comprobante) {
          $('#cuerpoComprobante').html('<div class="callout callout-danger">'
            + esc((r && r.msg) || 'No se pudo cargar el comprobante.') + '</div>');
          return;
        }
        var c = r.comprobante;
        var html = '';

        html += '<div class="row">';
        html += '<div class="col-md-6"><strong>Comprobante:</strong> '
          + esc(c.serie) + '-' + esc(c.numero) + ' (' + esc(c.tipo_de_comprobante == 1 ? 'Factura' : 'Boleta') + ')<br>';
        html += '<strong>Estado:</strong> ' + esc(c.estado) + '<br>';
        html += '<strong>Fecha emision:</strong> ' + esc(c.fecha_emision) + '<br>';
        html += '<strong>Cliente:</strong> ' + esc(c.cliente_denominacion) + ' '
          + esc(c.cliente_tipo_de_documento) + ' ' + esc(c.cliente_numero_de_documento) + '<br>';
        html += '<strong>Venta:</strong> ' + esc(c.venta_codigo) + '<br>';
        html += '<strong>Emitido por:</strong> ' + esc(c.usuario_nombre) + '<br>';
        html += '<strong>Intentos:</strong> ' + esc(c.intentos)
          + (c.ultimo_intento ? ' (ultimo: ' + esc(c.ultimo_intento) + ')' : '') + '</div>';

        html += '<div class="col-md-6">';
        html += '<strong>Subtotal:</strong> S/ ' + Number(c.subtotal || 0).toFixed(2) + '<br>';
        html += '<strong>IGV:</strong> S/ ' + Number(c.total_igv || 0).toFixed(2) + '<br>';
        html += '<strong>Total:</strong> S/ ' + Number(c.total || 0).toFixed(2) + '<br>';
        html += '<strong>Aceptada por SUNAT:</strong> '
          + (c.aceptada_por_sunat === null ? 'sin dato'
            : (Number(c.aceptada_por_sunat) === 1 ? 'Si' : 'No')) + '<br>';
        if (c.sunat_responsecode) {
          html += '<strong>Codigo SUNAT:</strong> ' + esc(c.sunat_responsecode) + '<br>';
        }
        if (c.sunat_description) {
          html += '<strong>Respuesta SUNAT:</strong> ' + esc(c.sunat_description) + '<br>';
        }
        if (c.sunat_soap_error) {
          html += '<strong>Error SOAP:</strong> ' + esc(c.sunat_soap_error) + '<br>';
        }
        if (c.anulacion_estado) {
          html += '<strong>Baja:</strong> ' + esc(c.anulacion_estado)
            + (c.anulacion_motivo ? ' (' + esc(c.anulacion_motivo) + ')' : '') + '<br>';
        }
        if (c.sunat_ticket_numero) {
          html += '<strong>Ticket SUNAT:</strong> ' + esc(c.sunat_ticket_numero) + '<br>';
        }
        html += '</div></div>';

        html += '<div class="row" style="margin-top:10px"><div class="col-md-12">';
        if (c.enlace) {
          html += '<a href="' + esc(c.enlace) + '" target="_blank" class="btn btn-xs btn-info">Ver en NubeFact</a> ';
        }
        if (c.enlace_del_pdf) {
          html += '<a href="' + esc(c.enlace_del_pdf) + '" target="_blank" class="btn btn-xs btn-info">PDF</a> ';
        }
        if (c.enlace_del_xml) {
          html += '<a href="' + esc(c.enlace_del_xml) + '" target="_blank" class="btn btn-xs btn-info">XML</a> ';
        }
        if (c.enlace_del_cdr) {
          html += '<a href="' + esc(c.enlace_del_cdr) + '" target="_blank" class="btn btn-xs btn-info">CDR</a>';
        }
        html += '</div></div>';

        if (c.cadena_para_codigo_qr) {
          html += '<div class="row" style="margin-top:10px"><div class="col-md-12">'
            + '<strong>Cadena QR:</strong><br><code style="word-break:break-all">'
            + esc(c.cadena_para_codigo_qr) + '</code></div></div>';
        }
        if (c.codigo_hash) {
          html += '<div class="row" style="margin-top:6px"><div class="col-md-12">'
            + '<strong>Hash:</strong> <code>' + esc(c.codigo_hash) + '</code></div></div>';
        }

        if (c.json_enviado) {
          html += '<div class="row" style="margin-top:10px"><div class="col-md-12">'
            + '<strong>JSON enviado:</strong>'
            + '<pre style="max-height:220px;overflow:auto;background:#f5f5f5;padding:8px;border-radius:3px">'
            + esc(c.json_enviado) + '</pre></div></div>';
        }
        if (c.json_respuesta) {
          html += '<div class="row"><div class="col-md-12">'
            + '<strong>Respuesta NubeFact:</strong>'
            + '<pre style="max-height:220px;overflow:auto;background:#f5f5f5;padding:8px;border-radius:3px">'
            + esc(c.json_respuesta) + '</pre></div></div>';
        }

        $('#cuerpoComprobante').html(html);
      })
      .fail(function (xhr) {
        var r = respuesta(xhr);
        $('#cuerpoComprobante').html('<div class="callout callout-danger">'
          + esc(r.msg || 'Error de conexion.') + '</div>');
      });
  });
})();
