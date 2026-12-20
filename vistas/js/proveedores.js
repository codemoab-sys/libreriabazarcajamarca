/*=============================================
MODULO: PROVEEDORES
=============================================*/
(function () {
  'use strict';

  var $tbody = $('#tablaProveedores');
  if (!$tbody.length) return;

  var TIPOS = {
    '6': 'RUC',
    '1': 'DNI',
    '00': 'Doc. diversos'
  };

  var estado = {
    busqueda: '',
    tipoDocumento: '',
    orden_estado: '',
    orden: 'razon_social',
    pagina: 1,
    porPagina: 25
  };

  var $form = $('#formProveedor');
  ConsultaDocumento.vincular({
    boton: '#btnConsultarProveedor', tipo: '#proveedorTipoDoc', numero: '#proveedorDocumento',
    nombre: '#proveedorRazonSocial', direccion: '#formProveedor [name="direccion"]'
  });

  function puedeGestionar() {
    if (window.tienePerfilAdminProveedores !== undefined) return window.tienePerfilAdminProveedores;
    return window.tienePerfilAdmin;
  }

  function puedeCambiarEstado() {
    if (window.puedeCambiarEstadoProveedores !== undefined) return window.puedeCambiarEstadoProveedores;
    return puedeGestionar();
  }

  function escapar(texto) {
    return String(texto === null || texto === undefined ? '' : texto)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function respuesta(xhrOuR) {
    var r = xhrOuR;
    if (xhrOuR && xhrOuR.responseJSON) r = xhrOuR.responseJSON;
    if (!r) r = {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function pintarFila(p, indice) {
    var activo = String(p.estado) === '1';
    var contacto = p.contacto || p.telefono || '—';
    var html = '<tr>' +
      '<td>' + indice + '</td>' +
      '<td><strong>' + escapar(p.numero_documento) + '</strong>' +
      '<br><small class="text-muted">' + escapar(TIPOS[p.tipo_documento] || p.tipo_documento) + '</small></td>' +
      '<td>' + escapar(p.razon_social) +
      (p.nombre_comercial ? '<br><small class="text-muted">' + escapar(p.nombre_comercial) + '</small>' : '') +
      '</td>' +
      '<td>' + escapar(p.direccion || '—') + '</td>' +
      '<td>' + escapar(contacto) + '</td>' +
      '<td class="text-right"><span class="label label-info">' + (parseInt(p.total_compras, 10) || 0) + '</span></td>' +
      '<td>' + (activo
        ? '<span class="label label-success">Activo</span>'
        : '<span class="label label-default">Inactivo</span>') + '</td>' +
      '<td>';

    if (puedeGestionar()) {
      html += '<div class="btn-group">' +
        '<button class="btn btn-primary btnEditarProveedor" data-id="' + p.id + '" title="Editar">' +
        '<i class="fa fa-pencil"></i></button>';
      if (puedeCambiarEstado()) {
        html += '<button class="btn ' + (activo ? 'btn-danger' : 'btn-success') + ' btnEstadoProveedor" ' +
          'data-id="' + p.id + '" data-estado="' + (activo ? '0' : '1') + '" ' +
          'data-nombre="' + escapar(p.razon_social) + '" title="' + (activo ? 'Desactivar' : 'Activar') + '">' +
          '<i class="fa fa-' + (activo ? 'times' : 'check') + '"></i></button>';
      }
      html += '</div>';
    } else {
      html += '<span class="text-muted">—</span>';
    }

    return html + '</td></tr>';
  }

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginacionProveedores').empty();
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

  function cargarProveedores() {
    $tbody.html('<tr><td colspan="8" class="text-center text-muted">Cargando proveedores...</td></tr>');

    $.ajax({
      url: 'ajax/proveedores.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: {
        accion: 'listar',
        busqueda: estado.busqueda,
        tipoDocumento: estado.tipoDocumento,
        estado: estado.orden_estado,
        orden: estado.orden,
        pagina: estado.pagina,
        porPagina: estado.porPagina
      }
    }).done(function (r) {
      if (!r || !r.ok) {
        $tbody.html('<tr><td colspan="8" class="text-center text-danger">No se pudo cargar el listado.</td></tr>');
        return;
      }

      var filas = r.datos || [];
      if (!filas.length) {
        $tbody.html('<tr><td colspan="8" class="text-center text-muted">' +
          'No hay proveedores que coincidan con la búsqueda.</td></tr>');
      } else {
        var html = '';
        var desde = ((r.pagina || 1) - 1) * (r.porPagina || 25);
        for (var i = 0; i < filas.length; i++) html += pintarFila(filas[i], desde + i + 1);
        $tbody.html(html);
      }

      estado.pagina = r.pagina || 1;
      pintarPaginacion(r.paginas || 1);

      var inicio = r.total ? ((estado.pagina - 1) * estado.porPagina) + 1 : 0;
      var hasta = Math.min(r.total || 0, inicio + filas.length - 1);
      $('#infoPaginaProveedores').text('Mostrando ' + inicio + ' - ' + hasta + ' de ' + (r.total || 0) + ' proveedores');
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      $tbody.html('<tr><td colspan="8" class="text-center text-danger">' +
        escapar(r.msg || 'Error de conexión con el servidor.') + '</td></tr>');
    });
  }

  /* ---------- FILTROS ---------- */

  var temporizador = null;
  $('#filtroBusquedaProveedor').on('keyup change', function () {
    clearTimeout(temporizador);
    var valor = $(this).val();
    temporizador = setTimeout(function () {
      estado.busqueda = valor;
      estado.pagina = 1;
      cargarProveedores();
    }, 350);
  });

  $('#filtroTipoDocProveedor').on('change', function () {
    estado.tipoDocumento = $(this).val();
    estado.pagina = 1;
    cargarProveedores();
  });

  $('#filtroEstadoProveedor').on('change', function () {
    estado.orden_estado = $(this).val();
    estado.pagina = 1;
    cargarProveedores();
  });

  $('#filtroOrdenProveedor').on('change', function () {
    estado.orden = $(this).val();
    estado.pagina = 1;
    cargarProveedores();
  });

  $(document).on('click', '#paginacionProveedores a', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    if (!p || p === estado.pagina) return;
    estado.pagina = p;
    cargarProveedores();
    $('html, body').animate({ scrollTop: 0 }, 200);
  });

  /* ---------- MODAL ---------- */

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
    limpiarErrores();
    $form[0].reset();
    $('#modalProveedor').modal('show');
  }

  $('#btnNuevoProveedor').on('click', function () {
    $('#proveedorAccion').val('crear');
    $('#proveedorId').val('');
    $('#proveedorTipoDoc').val('6');
    $('#tituloProveedor').text('Nuevo proveedor');
    prepararModal();
  });

  $(document).on('click', '.btnEditarProveedor', function () {
    var id = $(this).data('id');
    $('#proveedorAccion').val('editar');
    $('#proveedorId').val(id);
    $('#tituloProveedor').text('Editar proveedor');
    prepararModal();
    $('#btnGuardarProveedor').prop('disabled', true).text('Cargando...');

    $.ajax({
      url: 'ajax/proveedores.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'obtener', id: id }
    }).done(function (r) {
      var p = r && r.proveedor;
      if (!r || !r.ok || !p) {
        $('#modalProveedor').modal('hide');
        alertaError((r && r.msg) || 'No se pudo cargar el proveedor');
        return;
      }
      $('#proveedorTipoDoc').val(p.tipo_documento || '6');
      $('#proveedorDocumento').val(p.numero_documento || '');
      $('#proveedorRazonSocial').val(p.razon_social || '');
      $('#proveedorEstado').val(String(p.estado));
      $form.find('[name="nombre_comercial"]').val(p.nombre_comercial || '');
      $form.find('[name="direccion"]').val(p.direccion || '');
      $form.find('[name="telefono"]').val(p.telefono || '');
      $form.find('[name="email"]').val(p.email || '');
      $form.find('[name="contacto"]').val(p.contacto || '');
      $form.find('[name="observaciones"]').val(p.observaciones || '');
    }).fail(function (xhr) {
      $('#modalProveedor').modal('hide');
      alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
    }).always(function () {
      $('#btnGuardarProveedor').prop('disabled', false).text('Guardar proveedor');
    });
  });

  $(document).on('click', '.btnEstadoProveedor', function () {
    var id = $(this).data('id');
    var nuevo = String($(this).data('estado'));
    var nombre = $(this).data('nombre');

    alertaConfirmar(
      nuevo === '1' ? '¿Activar proveedor?' : '¿Desactivar proveedor?',
      'Se actualizará el estado de "' + nombre + '".',
      function () {
        $.ajax({
          url: 'ajax/proveedores.ajax.php',
          method: 'POST',
          dataType: 'json',
          data: { accion: 'cambiarEstado', id: id, estado: nuevo, _token: window.CSRF_TOKEN }
        }).done(function (r) {
          if (r && r.ok) {
            alertaExito(r.msg || 'Actualizado', 1200).then(function () { cargarProveedores(); });
          } else {
            alertaError((r && r.msg) || 'No se pudo actualizar');
          }
        }).fail(function (xhr) {
          alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
        });
      }
    );
  });

  /* ---------- GUARDAR ---------- */

  $form.on('submit', function (e) {
    e.preventDefault();
    limpiarErrores();

    var btn = $('#btnGuardarProveedor');
    btn.prop('disabled', true).text('Guardando...');

    $.ajax({
      url: 'ajax/proveedores.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $form.serialize()
    }).done(function (r) {
      if (r && r.ok) {
        $('#modalProveedor').modal('hide');
        alertaExito(r.msg || 'Proveedor guardado', 1200).then(function () { cargarProveedores(); });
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
      btn.prop('disabled', false).text('Guardar proveedor');
    });
  });

  cargarProveedores();
})();
