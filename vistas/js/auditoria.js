/*=============================================
MODULO: AUDITORIA
==============================================*/
(function () {
  'use strict';

  var $tbody = $('#tbodyAuditoria');
  if (!$tbody.length) return;

  var pagina = 1;
  var porPagina = 25;
  var temporizador = null;

  function esc(t) {
    return String(t === null || t === undefined ? '' : t)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/auditoria.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function cargar() {
    post({
      accion: 'listar',
      busqueda: $('#buscarAuditoria').val(),
      filtro_accion: $('#filtroAccionAuditoria').val(),
      id_usuario: $('#filtroUsuarioAuditoria').val(),
      fecha_desde: $('#auditoriaDesde').val(),
      fecha_hasta: $('#auditoriaHasta').val(),
      pagina: pagina,
      porPagina: porPagina
    }).done(function (r) {
      if (!r || !r.ok) return;

      var html = '';
      for (var i = 0; i < r.datos.length; i++) {
        var a = r.datos[i];
        html += '<tr>'
          + '<td>' + a.id + '</td>'
          + '<td><small>' + esc(a.fecha) + '</small></td>'
          + '<td><span class="label label-info">' + esc(a.accion) + '</span></td>'
          + '<td>' + esc(a.usuario || 'sistema') + '</td>'
          + '<td><small>' + esc(a.tabla || '-') + '</small></td>'
          + '<td><small>' + esc(a.detalle) + '</small></td>'
          + '<td><small>' + esc(a.ip) + '</small></td>'
          + '</tr>';
      }
      if (!r.datos.length) {
        html = '<tr><td colspan="7" class="text-center text-muted">'
          + 'No hay registros con los filtros indicados.</td></tr>';
      }
      $tbody.html(html);
      $('#totalAuditoria').text(r.total + ' registros');

      /* Paginacion */
      var pag = '';
      if (r.paginas > 1) {
        pag += '<div class="col-md-12"><ul class="pagination pull-right">';
        for (var p = 1; p <= r.paginas; p++) {
          if (p > 10) break;
          pag += '<li class="' + (p === r.pagina ? 'active' : '') + '">'
            + '<a href="#" data-pagina="' + p + '">' + p + '</a></li>';
        }
        pag += '</ul><span class="text-muted">Pagina ' + r.pagina + ' de ' + r.paginas + '</span></div>';
      }
      $('#paginacionAuditoria').html(pag);
    });
  }

  $('#buscarAuditoria').on('input', function () {
    if (temporizador) clearTimeout(temporizador);
    temporizador = setTimeout(function () { pagina = 1; cargar(); }, 350);
  });

  $('#filtroAccionAuditoria, #filtroUsuarioAuditoria, #auditoriaDesde, #auditoriaHasta').on('change', function () {
    pagina = 1;
    cargar();
  });

  $('#paginacionAuditoria').on('click', 'a[data-pagina]', function (e) {
    e.preventDefault();
    pagina = parseInt($(this).data('pagina'), 10) || 1;
    cargar();
  });
})();
