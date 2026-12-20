/*=============================================
MODULO: METODOS DE PAGO
==============================================*/
(function () {
  'use strict';

  var $form = $('#formMetodo');
  if (!$form.length) return;

  function respuesta(xhr) {
    var r = (xhr && xhr.responseJSON) || {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/metodos_pago.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function limpiarErrores() {
    $('#errorMetodoNombre').text('');
    $('#errorMetodoCodigo').text('');
    $('#errorMetodoTipo').text('');
    $('#formMetodo').find('.form-group').removeClass('has-error');
  }

  function marcarError(campo, mensaje) {
    var mapa = {
      nombre: '#errorMetodoNombre',
      codigo: '#errorMetodoCodigo',
      tipo: '#errorMetodoTipo'
    };
    var $destino = $(mapa[campo] || '');
    $destino.text(mensaje);
    $destino.closest('.form-group').addClass('has-error');
  }

  function pintarErrores(errores) {
    if (!errores) return;
    Object.keys(errores).forEach(function (campo) {
      marcarError(campo, errores[campo]);
    });
  }

  $('#btnNuevoMetodo').on('click', function () {
    limpiarErrores();
    $form[0].reset();
    $('#metodoAccion').val('crear');
    $('#metodoId').val('');
    $('#tituloMetodo').text('Nuevo método de pago');
    $('#modalMetodo').modal('show');
  });

  $(document).on('click', '.btnEditarMetodo', function () {
    var id = $(this).data('id');
    limpiarErrores();

    post({ accion: 'obtener', id: id })
      .done(function (r) {
        if (!r || !r.ok || !r.metodo) {
          alertaError((r && r.msg) || 'No se pudo cargar el metodo de pago.');
          return;
        }
        var m = r.metodo;
        $form[0].reset();
        $('#metodoAccion').val('editar');
        $('#metodoId').val(m.id);
        $('#metodoNombre').val(m.nombre);
        $('#metodoCodigo').val(m.codigo).prop('readonly', true);
        $('#metodoTipo').val(m.tipo);
        $('#metodoPermiteCambio').prop('checked', parseInt(m.permite_cambio, 10) === 1);
        $('#metodoActivo').val(String(m.activo));
        $('#metodoOrden').val(m.orden);
        $('#tituloMetodo').text('Editar método de pago');
        $('#modalMetodo').modal('show');
      })
      .fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexion.');
      });
  });

  $(document).on('click', '.btnEstadoMetodo', function () {
    var id = $(this).data('id');
    var nombre = $(this).data('nombre');
    var estado = parseInt($(this).data('estado'), 10);
    var nuevo = estado === 1 ? 0 : 1;

    alertaConfirmar(
      nuevo === 1 ? '¿Activar método de pago?' : '¿Desactivar método de pago?',
      'Se actualizará el estado de "' + nombre + '". '
        + (nuevo === 0 ? 'Dejará de ofrecerse en el punto de venta.' : ''),
      function () {
        post({ accion: 'cambiarEstado', id: id, estado: nuevo })
          .done(function (r) {
            if (r && r.ok) {
              alertaExito(r.msg || 'Método actualizado.', 1200).then(function () { location.reload(); });
            } else {
              alertaError((r && r.msg) || 'No se pudo actualizar el método.');
            }
          })
          .fail(function (xhr) {
            alertaError(respuesta(xhr).msg || 'Error de conexion.');
          });
      }
    );
  });

  $form.on('submit', function (e) {
    e.preventDefault();
    limpiarErrores();

    var datos = $form.serialize();
    /* El checkbox solo se envia cuando esta marcado. */
    if (!$('#metodoPermiteCambio').is(':checked')) {
      datos += '&permite_cambio=0';
    }

    var $btn = $('#btnGuardarMetodo').prop('disabled', true).text('Guardando...');

    $.ajax({
      url: 'ajax/metodos_pago.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: datos
    }).done(function (r) {
      if (r && r.ok) {
        $('#modalMetodo').modal('hide');
        alertaExito(r.msg || 'Método guardado.', 1200).then(function () { location.reload(); });
      } else {
        pintarErrores((r && r.errores) || {});
        alertaError((r && r.msg) || 'Revisa los campos marcados.');
      }
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      pintarErrores(r.errores);
      alertaError(r.msg || 'Error de conexion con el servidor.');
    }).always(function () {
      $btn.prop('disabled', false).text('Guardar');
    });
  });
})();
