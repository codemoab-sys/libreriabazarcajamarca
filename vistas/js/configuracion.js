/*=============================================
MODULO: CONFIGURACION
=============================================*/
(function () {
  'use strict';

  var $formularios = $('.formConfiguracion');

  function respuesta(xhrOuR) {
    var r = xhrOuR;
    if (xhrOuR && xhrOuR.responseJSON) r = xhrOuR.responseJSON;
    if (!r) r = {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function limpiarErrores($form) {
    $form.find('.form-group').removeClass('has-error');
    $form.find('.help-block.error').remove();
  }

  function pintarErrores($form, errores) {
    if (!errores) return;
    Object.keys(errores).forEach(function (clave) {
      var $input = $form.find('[name="datos[' + clave + ']"]');
      if (!$input.length) return;
      $input.closest('.form-group')
        .addClass('has-error')
        .find('.help-block')
        .filter(':not(.error)')
        .after('<span class="help-block error text-danger">' + errores[clave] + '</span>');
    });
  }

  $formularios.on('submit', function (e) {
    e.preventDefault();

    var $form = $(this);
    var $btn = $form.find('button[type="submit"]');
    limpiarErrores($form);
    $btn.prop('disabled', true);

    $.ajax({
      url: 'ajax/configuracion.ajax.php',
      method: 'POST',
      data: $form.serialize() + '&grupo=' + encodeURIComponent($form.data('grupo')) + '&accion=guardar',
      dataType: 'json'
    }).done(function (r) {
      if (!r || !r.ok) {
        alertaError((r && r.msg) || 'No se pudo guardar la configuración.');
        pintarErrores($form, r && r.errores);
        return;
      }
      alertaExito(r.msg || 'Configuración guardada.', 1200);
      setTimeout(function () { location.reload(); }, 1300);
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      alertaError(r.msg || 'Error de conexión con el servidor.');
      pintarErrores($form, r.errores);
    }).always(function () {
      $btn.prop('disabled', false);
    });
  });

  $('#formSeries').on('submit', function (e) {
    e.preventDefault();

    var $form = $(this);
    var $btn = $form.find('button[type="submit"]');
    $('#errorSeries').text('');
    $btn.prop('disabled', true);

    $.ajax({
      url: 'ajax/configuracion.ajax.php',
      method: 'POST',
      data: $form.serialize() + '&accion=guardarSeries',
      dataType: 'json'
    }).done(function (r) {
      if (!r || !r.ok) {
        $('#errorSeries').text((r && r.msg) || 'No se pudieron guardar las series.');
        return;
      }
      alertaExito(r.msg || 'Series actualizadas.', 1200);
      setTimeout(function () { location.reload(); }, 1300);
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      $('#errorSeries').text(r.msg || 'Error de conexión con el servidor.');
    }).always(function () {
      $btn.prop('disabled', false);
    });
  });

  $('.formMarca').on('submit', function (e) {
    e.preventDefault();

    var $form = $(this);
    var $btn = $form.find('button[type="submit"]');
    var datos = new FormData(this);
    datos.append('accion', 'subirImagenMarca');
    $btn.prop('disabled', true);

    $.ajax({
      url: 'ajax/configuracion.ajax.php',
      method: 'POST',
      data: datos,
      processData: false,
      contentType: false,
      dataType: 'json'
    }).done(function (r) {
      if (!r || !r.ok) {
        alertaError((r && r.msg) || 'No se pudo subir la imagen.');
        return;
      }
      alertaExito(r.msg || 'Imagen actualizada.', 1200);
      setTimeout(function () { location.reload(); }, 1300);
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      alertaError(r.msg || 'Error al subir la imagen.');
    }).always(function () {
      $btn.prop('disabled', false);
    });
  });
})();
