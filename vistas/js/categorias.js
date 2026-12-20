/*=============================================
MODULO: CATEGORIAS
=============================================*/
(function () {
  'use strict';

  var $form = $('#formCategoria');
  if (!$form.length) return;

  function limpiarErrores() {
    $('#errorCategoriaNombre').text('');
    $('#categoriaNombre').closest('.form-group').removeClass('has-error');
  }

  function marcarError(campo, mensaje) {
    if (campo === 'nombre') {
      $('#errorCategoriaNombre').text(mensaje);
      $('#categoriaNombre').closest('.form-group').addClass('has-error');
    }
  }

  $('#btnNuevaCategoria').on('click', function () {
    limpiarErrores();
    $form[0].reset();
    $('#categoriaAccion').val('crear');
    $('#categoriaId').val('');
    $('#categoriaNombre').val('');
    $('#grupoEstadoCategoria').hide();
    $('#tituloCategoria').text('Nueva categoría');
    $('#modalCategoria').modal('show');
  });

  $(document).on('click', '.btnEditarCategoria', function () {
    limpiarErrores();
    $form[0].reset();
    $('#categoriaAccion').val('editar');
    $('#categoriaId').val($(this).data('id'));
    $('#categoriaNombre').val($(this).data('nombre'));
    $('#grupoEstadoCategoria').show();
    $('#grupoEstadoCategoria select').val(String($(this).data('estado')));
    $('#tituloCategoria').text('Editar categoría');
    $('#modalCategoria').modal('show');
  });

  $(document).on('click', '.btnEliminarCategoria', function () {
    var id = $(this).data('id');
    var nombre = $(this).data('nombre');
    alertaConfirmar(
      '¿Eliminar la categoría?',
      'Se eliminará "' + nombre + '". Si tiene productos asociados no será posible.',
      function () {
        $.ajax({
          url: 'ajax/categorias.ajax.php',
          method: 'POST',
          data: { accion: 'eliminar', id: id, _token: window.CSRF_TOKEN },
          dataType: 'json'
        }).done(function (r) {
          if (r && r.ok) {
            alertaExito(r.msg || 'Eliminada', 1200).then(function () { location.reload(); });
          } else {
            alertaError((r && r.msg) || 'No se pudo eliminar');
          }
        }).fail(function (xhr) {
          var r = xhr.responseJSON || {};
          alertaError(r.msg || 'Error de conexion');
        });
      }
    );
  });

  $form.on('submit', function (e) {
    e.preventDefault();
    limpiarErrores();

    var btn = $('#btnGuardarCategoria');
    btn.prop('disabled', true).text('Guardando...');

    $.ajax({
      url: 'ajax/categorias.ajax.php',
      method: 'POST',
      data: $form.serialize(),
      dataType: 'json'
    }).done(function (r) {
      if (r && r.ok) {
        $('#modalCategoria').modal('hide');
        alertaExito(r.msg || 'Guardado', 1200).then(function () { location.reload(); });
      } else {
        if (r && r.errores && r.errores.nombre) marcarError('nombre', r.errores.nombre);
        alertaError((r && r.msg) || 'Revisa los campos marcados.');
      }
    }).fail(function (xhr) {
      var r = xhr.responseJSON || {};
      if (r.errores && r.errores.nombre) marcarError('nombre', r.errores.nombre);
      alertaError(r.msg || 'Error de conexion con el servidor.');
    }).always(function () {
      btn.prop('disabled', false).text('Guardar');
    });
  });
})();
