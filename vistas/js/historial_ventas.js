(function () {
  'use strict';

  var $tabla = $('#tablaHistorialVentas');
  if (!$tabla.length) return;

  var estado = {
    pagina: 1,
    porPagina: 20,
    busqueda: '',
    tipo_comprobante: '',
    estado: '',
    fecha_desde: '',
    fecha_hasta: ''
  };

  function escapar(valor) {
    return String(valor === null || valor === undefined ? '' : valor)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function soles(valor) {
    return 'S/ ' + Number(valor || 0).toFixed(2);
  }

  function nombreDocumento(tipo) {
    if (tipo === 'FACTURA') return 'Factura';
    if (tipo === 'BOLETA') return 'Boleta';
    return 'Nota de venta';
  }

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginasHistorialVentas').empty();
    if (totalPaginas <= 1) return;

    var inicio = Math.max(1, estado.pagina - 2);
    var fin = Math.min(totalPaginas, inicio + 4);
    inicio = Math.max(1, fin - 4);

    function agregar(pagina, texto, clase) {
      $ul.append('<li class="' + (clase || '') + '"><a href="#" data-pagina="' +
        pagina + '">' + texto + '</a></li>');
    }

    agregar(Math.max(1, estado.pagina - 1), '&laquo;',
      estado.pagina <= 1 ? 'disabled' : '');
    for (var i = inicio; i <= fin; i++) {
      agregar(i, String(i), i === estado.pagina ? 'active' : '');
    }
    agregar(Math.min(totalPaginas, estado.pagina + 1), '&raquo;',
      estado.pagina >= totalPaginas ? 'disabled' : '');
  }

  function pintar(r) {
    var filas = r.datos || [];
    if (!filas.length) {
      $tabla.html('<tr><td colspan="10" class="text-center text-muted">No hay ventas para mostrar.</td></tr>');
    } else {
      var html = '';
      for (var i = 0; i < filas.length; i++) {
        var venta = filas[i];
        var tipo = String(venta.tipo_comprobante || 'NOTA');
        var tipoHtml = '<strong>' + escapar(nombreDocumento(tipo)) + '</strong>';
        if (tipo === 'BOLETA' || tipo === 'FACTURA') {
          if (venta.comprobante_serie) {
            tipoHtml += '<br><small>' + escapar(
              venta.comprobante_serie + '-' + venta.comprobante_numero
            ) + '</small>';
          } else {
            tipoHtml += '<br><small class="text-warning">Pendiente de emitir</small>';
          }
          if (venta.comprobante_estado) {
            tipoHtml += '<br><small class="text-muted">' + escapar(venta.comprobante_estado) + '</small>';
          }
        } else {
          tipoHtml += '<br><small class="text-muted">Documento interno</small>';
        }

        var estadoClass = venta.estado === 'CONFIRMADA' ? 'label-success' : 'label-danger';
        html += '<tr>' +
          '<td>' + escapar(venta.codigo) + '</td>' +
          '<td>' + tipoHtml + '</td>' +
          '<td>' + escapar(String(venta.fecha || '').substring(0, 16)) + '</td>' +
          '<td>' + escapar(venta.cliente) + '</td>' +
          '<td>' + escapar(venta.metodos || '—') + '</td>' +
          '<td class="text-center">' + (parseInt(venta.items, 10) || 0) + '</td>' +
          '<td class="text-right">' + soles(venta.total) + '</td>' +
          '<td><span class="label ' + estadoClass + '">' + escapar(venta.estado) + '</span></td>' +
          '<td>' + escapar(venta.usuario) + '</td>' +
          '<td><a class="btn btn-xs btn-info" target="_blank" rel="noopener" ' +
            'href="index.php?ruta=ticket&amp;id=' + encodeURIComponent(venta.id) + '">' +
            '<i class="fa fa-eye"></i> Ver</a></td>' +
          '</tr>';
      }
      $tabla.html(html);
    }

    estado.pagina = r.pagina || 1;
    pintarPaginacion(r.paginas || 1);
    var desde = r.total ? ((estado.pagina - 1) * estado.porPagina) + 1 : 0;
    var hasta = Math.min(r.total || 0, desde + filas.length - 1);
    $('#infoHistorialVentas').text('Mostrando ' + desde + ' - ' + hasta + ' de ' +
      (r.total || 0) + ' ventas');
  }

  function cargar() {
    $tabla.html('<tr><td colspan="10" class="text-center text-muted">Cargando ventas...</td></tr>');
    $.ajax({
      url: 'ajax/pos.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN, accion: 'listar' }, estado)
    }).done(function (r) {
      if (r && r.ok) {
        pintar(r);
      } else {
        $tabla.html('<tr><td colspan="10" class="text-center text-danger">No se pudo cargar el historial.</td></tr>');
      }
    }).fail(function () {
      $tabla.html('<tr><td colspan="10" class="text-center text-danger">Error al consultar el historial.</td></tr>');
    });
  }

  function filtrar() {
    estado.busqueda = $('#buscarHistorialVentas').val();
    estado.tipo_comprobante = $('#tipoHistorialVentas').val();
    estado.estado = $('#estadoHistorialVentas').val();
    estado.fecha_desde = $('#desdeHistorialVentas').val();
    estado.fecha_hasta = $('#hastaHistorialVentas').val();
    estado.pagina = 1;
    cargar();
  }

  $('#filtrarHistorialVentas').on('click', filtrar);
  $('#buscarHistorialVentas').on('keypress', function (e) {
    if (e.which === 13) {
      e.preventDefault();
      filtrar();
    }
  });
  $('#limpiarHistorialVentas').on('click', function () {
    $('#buscarHistorialVentas, #desdeHistorialVentas, #hastaHistorialVentas').val('');
    $('#tipoHistorialVentas, #estadoHistorialVentas').val('');
    estado.busqueda = '';
    estado.tipo_comprobante = '';
    estado.estado = '';
    estado.fecha_desde = '';
    estado.fecha_hasta = '';
    estado.pagina = 1;
    cargar();
  });
  $(document).on('click', '#paginasHistorialVentas a', function (e) {
    e.preventDefault();
    var pagina = parseInt($(this).data('pagina'), 10);
    if (!pagina || pagina === estado.pagina) return;
    estado.pagina = pagina;
    cargar();
  });

  cargar();
})();
