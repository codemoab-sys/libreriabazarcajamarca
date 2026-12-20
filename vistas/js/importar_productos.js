/*=============================================
MODULO: IMPORTACION MASIVA DE PRODUCTOS
==============================================*/
(function () {
  'use strict';

  var $panel = $('#panelPrevia');
  if (!$panel.length) return;

  function esc(t) {
    return String(t === null || t === undefined ? '' : t)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/importar_productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function postArchivo(formData) {
    return $.ajax({
      url: 'ajax/importar_productos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: formData,
      contentType: false,
      processData: false
    });
  }

  /*---------- ANALIZAR ----------*/

  $('#btnAnalizarCsv').on('click', function () {
    var input = document.getElementById('archivoCsv');
    if (!input || !input.files || !input.files.length) {
      alertaError('Selecciona un archivo CSV.');
      return;
    }

    var $btn = $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Analizando...');
    $('#avanceImportacion').html('');

    var formData = new FormData();
    formData.append('accion', 'analizar');
    formData.append('_token', window.CSRF_TOKEN);
    formData.append('archivo', input.files[0]);

    postArchivo(formData)
      .done(function (r) {
        if (!r || !r.ok) {
          alertaError((r && r.msg) || 'No se pudo analizar el archivo.');
          return;
        }
        pintarPrevia(r);
      })
      .fail(function (xhr) {
        var rr = (xhr && xhr.responseJSON) || {};
        alertaError(rr.msg || 'Error de conexion con el servidor.');
      })
      .always(function () {
        $btn.prop('disabled', false).html('<i class="fa fa-search"></i> Analizar archivo');
      });
  });

  function pintarPrevia(r) {
    $('#totalFilas').text(r.total_filas);
    $('#filasValidas').text(r.validas);
    $('#filasConError').text((r.errores || []).length);

    /* Tabla de errores */
    var htmlErr = '';
    if ((r.errores || []).length) {
      htmlErr = '<div class="callout callout-danger">'
        + '<h4>Filas descartadas</h4>'
        + '<div class="table-responsive" style="max-height:260px;overflow:auto">'
        + '<table class="table table-bordered table-striped" style="margin-bottom:0">'
        + '<thead><tr><th style="width:80px">Fila</th><th style="width:160px">Código</th>'
        + '<th>Motivo</th></tr></thead><tbody>';
      for (var i = 0; i < r.errores.length; i++) {
        var e = r.errores[i];
        htmlErr += '<tr><td>' + esc(e.linea) + '</td><td>' + esc(e.codigo) + '</td>'
          + '<td>' + esc(e.motivo) + '</td></tr>';
      }
      htmlErr += '</tbody></table></div></div>';
    }
    $('#tablaErrores').html(htmlErr);

    /* Muestra de filas validas */
    var htmlMuestra = '<h4>Filas listas para importar (primeras 20)</h4>'
      + '<table class="table table-bordered table-striped">'
      + '<thead><tr><th>Código</th><th>Nombre</th><th class="text-right">Compra</th>'
      + '<th class="text-right">Venta</th><th class="text-right">Stock</th><th>Unidad</th></tr></thead><tbody>';
    for (var j = 0; j < (r.muestra || []).length; j++) {
      var m = r.muestra[j];
      htmlMuestra += '<tr><td>' + esc(m.codigo) + '</td><td>' + esc(m.nombre) + '</td>'
        + '<td class="text-right">' + Number(m.precio_compra).toFixed(2) + '</td>'
        + '<td class="text-right">' + Number(m.precio_venta).toFixed(2) + '</td>'
        + '<td class="text-right">' + Number(m.stock).toFixed(3) + '</td>'
        + '<td>' + esc(m.unidad_medida) + '</td></tr>';
    }
    htmlMuestra += '</tbody></table>';
    $('#tablaMuestra').html(htmlMuestra);

    $panel.show();
  }

  /*---------- CONFIRMAR ----------*/

  $('#btnConfirmarImportacion').on('click', function () {
    var $btn = $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Importando...');

    post({ accion: 'importar' })
      .done(function (r) {
        if (!r || !r.ok) {
          alertaError((r && r.msg) || 'No se pudo importar.');
          return;
        }
        Swal.fire('Importación completada', r.msg, 'success').then(function () {
          window.location.href = 'productos';
        });
      })
      .fail(function (xhr) {
        var rr = (xhr && xhr.responseJSON) || {};
        alertaError(rr.msg || 'Error de conexion con el servidor.');
      })
      .always(function () {
        $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Confirmar importación');
      });
  });

  $('#btnCancelarImportacion').on('click', function () {
    $panel.hide();
    $('#archivoCsv').val('');
    $('#tablaErrores').html('');
    $('#tablaMuestra').html('');
  });
})();
