/*=============================================
MODULO: CLIENTES
=============================================*/
(function () {
  'use strict';

  var $tbody = $('#tablaClientes');
  if (!$tbody.length) return;

  var TIPOS = {
    '-': 'Sin documento',
    '1': 'DNI',
    '4': 'Carné extranjería',
    '6': 'RUC',
    '7': 'Pasaporte',
    'A': 'Cédula diplomática'
  };

  var estado = {
    busqueda: '',
    tipoDocumento: '',
    orden_estado: '',
    orden: 'nombre',
    pagina: 1,
    porPagina: 25
  };

  var $form = $('#formCliente');
  ConsultaDocumento.vincular({
    boton: '#btnConsultarCliente', tipo: '#clienteTipoDoc', numero: '#clienteDocumento',
    nombre: '#clienteNombre', direccion: '#formCliente [name="direccion"]', ubigeo: '#formCliente [name="ubigeo"]'
  });

  /* La vista publica su propio permiso; si no existe se usa el de administracion */
  function puedeGestionar() {
    if (window.tienePerfilAdminClientes !== undefined) return window.tienePerfilAdminClientes;
    return window.tienePerfilAdmin;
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

  function pintarFila(c, indice) {
    var activo = String(c.estado) === '1';
    var html = '<tr>' +
      '<td>' + indice + '</td>' +
      '<td><strong>' + escapar(c.numero_documento) + '</strong>' +
      '<br><small class="text-muted">' + escapar(TIPOS[c.tipo_documento] || c.tipo_documento) + '</small></td>' +
      '<td>' + escapar(c.nombre) + '</td>' +
      '<td>' + escapar(c.direccion || '—') + '</td>' +
      '<td>' + escapar(c.telefono || '—') + '</td>' +
      '<td class="text-right"><span class="label label-info">' + (parseInt(c.total_ventas, 10) || 0) + '</span></td>' +
      '<td>' + (activo
        ? '<span class="label label-success">Activo</span>'
        : '<span class="label label-default">Inactivo</span>') + '</td>' +
      '<td>';

    if (puedeGestionar()) {
      html += '<div class="btn-group">' +
        '<button class="btn btn-primary btnEditarCliente" data-id="' + c.id + '" title="Editar">' +
        '<i class="fa fa-pencil"></i></button>';
      if (String(c.tipo_documento) !== '-') {
        html += '<button class="btn ' + (activo ? 'btn-danger' : 'btn-success') + ' btnEstadoCliente" ' +
          'data-id="' + c.id + '" data-estado="' + (activo ? '0' : '1') + '" ' +
          'data-nombre="' + escapar(c.nombre) + '" title="' + (activo ? 'Desactivar' : 'Activar') + '">' +
          '<i class="fa fa-' + (activo ? 'times' : 'check') + '"></i></button>';
      }
      html += '</div>';
    } else {
      html += '<span class="text-muted">—</span>';
    }

    return html + '</td></tr>';
  }

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginacionClientes').empty();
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

  function cargarClientes() {
    $tbody.html('<tr><td colspan="8" class="text-center text-muted">Cargando clientes...</td></tr>');

    $.ajax({
      url: 'ajax/clientes.ajax.php',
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
          'No hay clientes que coincidan con la búsqueda.</td></tr>');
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
      $('#infoPaginaClientes').text('Mostrando ' + inicio + ' - ' + hasta + ' de ' + (r.total || 0) + ' clientes');
    }).fail(function (xhr) {
      var r = respuesta(xhr);
      $tbody.html('<tr><td colspan="8" class="text-center text-danger">' +
        escapar(r.msg || 'Error de conexión con el servidor.') + '</td></tr>');
    });
  }

  /* ---------- FILTROS ---------- */

  var temporizador = null;
  $('#filtroBusquedaCliente').on('keyup change', function () {
    clearTimeout(temporizador);
    var valor = $(this).val();
    temporizador = setTimeout(function () {
      estado.busqueda = valor;
      estado.pagina = 1;
      cargarClientes();
    }, 350);
  });

  $('#filtroTipoDocCliente').on('change', function () {
    estado.tipoDocumento = $(this).val();
    estado.pagina = 1;
    cargarClientes();
  });

  $('#filtroEstadoCliente').on('change', function () {
    estado.orden_estado = $(this).val();
    estado.pagina = 1;
    cargarClientes();
  });

  $('#filtroOrdenCliente').on('change', function () {
    estado.orden = $(this).val();
    estado.pagina = 1;
    cargarClientes();
  });

  $(document).on('click', '#paginacionClientes a', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    if (!p || p === estado.pagina) return;
    estado.pagina = p;
    cargarClientes();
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
    $('#modalCliente').modal('show');
  }

  $('#btnNuevoCliente').on('click', function () {
    $('#clienteAccion').val('crear');
    $('#clienteId').val('');
    $('#clienteTipoDoc').val('1');
    $('#tituloCliente').text('Nuevo cliente');
    prepararModal();
  });

  $(document).on('click', '.btnEditarCliente', function () {
    var id = $(this).data('id');
    $('#clienteAccion').val('editar');
    $('#clienteId').val(id);
    $('#tituloCliente').text('Editar cliente');
    prepararModal();
    $('#btnGuardarCliente').prop('disabled', true).text('Cargando...');

    $.ajax({
      url: 'ajax/clientes.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'obtener', id: id }
    }).done(function (r) {
      var c = r && r.cliente;
      if (!r || !r.ok || !c) {
        $('#modalCliente').modal('hide');
        alertaError((r && r.msg) || 'No se pudo cargar el cliente');
        return;
      }
      $('#clienteTipoDoc').val(c.tipo_documento || '-');
      $('#clienteDocumento').val(c.numero_documento || '');
      $('#clienteNombre').val(c.nombre || '');
      $('#clienteEstado').val(String(c.estado));
      $form.find('[name="direccion"]').val(c.direccion || '');
      $form.find('[name="telefono"]').val(c.telefono || '');
      $form.find('[name="email"]').val(c.email || '');
      $form.find('[name="ubigeo"]').val(c.ubigeo || '');
      $form.find('[name="observaciones"]').val(c.observaciones || '');
    }).fail(function (xhr) {
      $('#modalCliente').modal('hide');
      alertaError(respuesta(xhr).msg || 'Error de conexión con el servidor.');
    }).always(function () {
      $('#btnGuardarCliente').prop('disabled', false).text('Guardar cliente');
    });
  });

  $(document).on('click', '.btnEstadoCliente', function () {
    var id = $(this).data('id');
    var nuevo = String($(this).data('estado'));
    var nombre = $(this).data('nombre');

    alertaConfirmar(
      nuevo === '1' ? '¿Activar cliente?' : '¿Desactivar cliente?',
      'Se actualizará el estado de "' + nombre + '".',
      function () {
        $.ajax({
          url: 'ajax/clientes.ajax.php',
          method: 'POST',
          dataType: 'json',
          data: { accion: 'cambiarEstado', id: id, estado: nuevo, _token: window.CSRF_TOKEN }
        }).done(function (r) {
          if (r && r.ok) {
            alertaExito(r.msg || 'Actualizado', 1200).then(function () { cargarClientes(); });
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

    var btn = $('#btnGuardarCliente');
    btn.prop('disabled', true).text('Guardando...');

    $.ajax({
      url: 'ajax/clientes.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $form.serialize()
    }).done(function (r) {
      if (r && r.ok) {
        $('#modalCliente').modal('hide');
        alertaExito(r.msg || 'Cliente guardado', 1200).then(function () { cargarClientes(); });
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
      btn.prop('disabled', false).text('Guardar cliente');
    });
  });

  cargarClientes();
})();
