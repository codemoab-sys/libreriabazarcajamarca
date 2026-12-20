/*=============================================
MODULO: COMPRAS
=============================================*/
(function () {
  'use strict';

  var $tabla = $('#tablaCompras');
  var $formulario = $('#formCompra');
  /* Trabajamos en la lista (compras) o en la pagina del formulario (nueva_compra). */
  if (!$tabla.length && !$formulario.length) return;

  function esPaginaFormulario() {
    return $formulario.length > 0 && !$tabla.length;
  }

  function refrescarListado() {
    if (!$tabla.length) return;
    cargarCompras();
    cargarResumen();
  }

  var IGV = Number(window.COMPRAS_IGV || 18);
  var puedeGestionar = window.tienePerfilCompras === true;
  var puedeAnular = window.tienePerfilAnularCompras === true;

  var listado = { pagina: 1, porPagina: 15, busqueda: '', estado: '', fecha_desde: '', fecha_hasta: '' };
  var lineas = [];
  var proveedoresCargados = false;
  var cargandoProveedores = false;
  var pendientesProveedor = [];
  var temporizadorBusquedaProducto = null;

  /*---------- UTILIDADES ----------*/

  function escapar(texto) {
    return String(texto === null || texto === undefined ? '' : texto)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function soles(valor) {
    return 'S/ ' + Number(valor || 0).toFixed(2);
  }

  function num(valor, dec) {
    return Number(valor || 0).toFixed(dec === undefined ? 2 : dec);
  }

  /* El numero de documento se captura en dos campos (serie y numero)
     y se guarda en la base como uno solo: F001-000123 */
  function componerNumeroDocumento() {
    var serie = $.trim($('#compraSerie').val() || '');
    var numero = $.trim($('#compraNumero').val() || '');
    if (serie && numero) return serie + '-' + numero;
    return serie || numero;
  }

  function partirNumeroDocumento(documento) {
    documento = $.trim(documento || '');
    if (!documento) return { serie: '', numero: '' };
    var ultima = documento.lastIndexOf('-');
    if (ultima <= 0) return { serie: '', numero: documento };
    return {
      serie: documento.substring(0, ultima),
      numero: documento.substring(ultima + 1)
    };
  }

  function respuesta(xhr) {
    var r = (xhr && xhr.responseJSON) || {};
    if (r.ok === undefined) r.ok = false;
    return r;
  }

  function post(datos) {
    return $.ajax({
      url: 'ajax/compras.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: $.extend({ _token: window.CSRF_TOKEN }, datos)
    });
  }

  function limpiarErrores() {
    $('#formCompra').find('.help-block[data-error]').text('');
    $('#formAnularCompra').find('.help-block[data-error]').text('');
  }

  function pintarErrores(errores, $form) {
    if (!errores) return;
    $form.find('.help-block[data-error]').text('');
    $.each(errores, function (campo, mensaje) {
      if (Array.isArray(mensaje)) mensaje = mensaje.join(' ');
      var $destino = $form.find('.help-block[data-error="' + campo + '"]');
      if ($destino.length) $destino.text(mensaje);
    });
  }

  var ESTADOS = {
    BORRADOR: 'label-default',
    REGISTRADA: 'label-success',
    ANULADA: 'label-danger'
  };

  /*---------- LISTADO ----------*/

  function pintarPaginacion(totalPaginas) {
    var $ul = $('#paginacionCompras').empty();
    if (totalPaginas <= 1) return;

    function item(pagina, texto, activo, deshabilitado) {
      return '<li class="' + (activo ? ' active' : '') + (deshabilitado ? ' disabled' : '') + '">' +
        '<a href="#" data-pagina="' + pagina + '">' + texto + '</a></li>';
    }

    $ul.append(item(Math.max(1, listado.pagina - 1), '&laquo;', false, listado.pagina <= 1));

    var inicio = Math.max(1, listado.pagina - 2);
    var fin = Math.min(totalPaginas, inicio + 4);
    inicio = Math.max(1, fin - 4);
    for (var i = inicio; i <= fin; i++) {
      $ul.append(item(i, String(i), i === listado.pagina, false));
    }
    $ul.append(item(Math.min(totalPaginas, listado.pagina + 1), '&raquo;',
      false, listado.pagina >= totalPaginas));
  }

  function accionesFila(c) {
    var html = '<button class="btn btn-xs btn-info btnVerCompra" data-id="' + c.id + '" title="Ver">' +
      '<i class="fa fa-eye"></i></button> ';

    if (puedeGestionar && c.estado === 'BORRADOR') {
      html += '<button class="btn btn-xs btn-primary btnEditarCompra" data-id="' + c.id + '" title="Editar">' +
        '<i class="fa fa-pencil"></i></button> ' +
        '<button class="btn btn-xs btn-success btnRegistrarCompra" data-id="' + c.id + '" title="Registrar">' +
        '<i class="fa fa-check"></i></button> ' +
        '<button class="btn btn-xs btn-danger btnEliminarCompra" data-id="' + c.id + '" title="Eliminar">' +
        '<i class="fa fa-trash"></i></button>';
    } else if (puedeAnular && c.estado === 'REGISTRADA') {
      html += '<button class="btn btn-xs btn-warning btnAnularCompra" data-id="' + c.id + '" title="Anular">' +
        '<i class="fa fa-ban"></i></button>';
    }

    /* Cuentas por pagar: compra a credito con saldo pendiente */
    if (puedeGestionar && Number(c.saldo) > 0) {
      html += ' <button class="btn btn-xs btn-success btnPagarCompra" data-id="' + c.id +
        '" data-saldo="' + Number(c.saldo) + '" title="Registrar pago">' +
        '<i class="fa fa-money"></i></button>';
    }

    return html;
  }

  function pintarCompras(r) {
    var filas = r.datos || [];

    if (!filas.length) {
      $tabla.html('<tr><td colspan="10" class="text-center text-muted">' +
        'No se encontraron compras con los filtros actuales.</td></tr>');
    } else {
      var html = '';
      for (var i = 0; i < filas.length; i++) {
        var c = filas[i];
        var clase = ESTADOS[c.estado] || 'label-default';
        var numero = c.numero_comprobante
          ? escapar(c.tipo_comprobante) + ' ' + escapar(c.numero_comprobante)
          : '<span class="text-muted">S/ comprobante</span>';
        var saldo = Number(c.saldo) || 0;

        html += '<tr>' +
          '<td>' + c.id + '</td>' +
          '<td>' + escapar(String(c.fecha).substring(0, 10)) + '</td>' +
          '<td>' + escapar(c.proveedor) +
            (c.proveedor_documento ? '<br><small class="text-muted">RUC/DNI ' + escapar(c.proveedor_documento) + '</small>' : '') +
          '</td>' +
          '<td>' + numero + '</td>' +
          '<td class="text-center">' + (parseInt(c.items, 10) || 0) + '</td>' +
          '<td class="text-right">' + soles(c.total) + '</td>' +
          '<td class="text-right">' + (saldo > 0
            ? '<span class="label label-danger" title="Saldo pendiente (cuentas por pagar)">Pend. ' + soles(saldo) + '</span>'
            : '<span class="text-muted">—</span>') + '</td>' +
          '<td><span class="label ' + clase + '">' + escapar(c.estado) + '</span></td>' +
          '<td>' + escapar(c.responsable) + '</td>' +
          '<td class="text-center">' + accionesFila(c) + '</td>' +
          '</tr>';
      }
      $tabla.html(html);
    }

    listado.pagina = r.pagina || 1;
    pintarPaginacion(r.paginas || 1);
  }

  function cargarCompras() {
    $tabla.html('<tr><td colspan="10" class="text-center text-muted">Cargando compras...</td></tr>');

    post({
      accion: 'listar',
      busqueda: listado.busqueda,
      estado: listado.estado,
      fecha_desde: listado.fecha_desde,
      fecha_hasta: listado.fecha_hasta,
      pagina: listado.pagina,
      porPagina: listado.porPagina
    })
      .done(function (r) {
        if (r && r.ok) pintarCompras(r);
        else $tabla.html('<tr><td colspan="10" class="text-center text-danger">No se pudo cargar el listado.</td></tr>');
      })
      .fail(function () {
        $tabla.html('<tr><td colspan="10" class="text-center text-danger">Error al consultar el servidor.</td></tr>');
      });
  }

  function cargarResumen() {
    post({ accion: 'metadatos' }).done(function (r) {
      if (!r || !r.ok || !r.resumen) return;
      $('#kpiComprasRegistradas').text(String(r.resumen.registradas || 0));
      $('#kpiComprasBorradores').text(String(r.resumen.borradores || 0));
      $('#kpiComprasAnuladas').text(String(r.resumen.anuladas || 0));
      $('#kpiComprasMonto').text(soles(r.resumen.monto_registradas));
    });
  }

  /*---------- FILTROS ----------*/

  function leerFiltros() {
    listado.busqueda = $('#filtroBusquedaCompra').val();
    listado.estado = $('#filtroEstadoCompra').val();
    listado.fecha_desde = $('#filtroDesde').val();
    listado.fecha_hasta = $('#filtroHasta').val();
    listado.pagina = 1;
  }

  $('#btnFiltrarCompras').on('click', function () { leerFiltros(); cargarCompras(); });

  $('#filtroBusquedaCompra').on('keypress', function (e) {
    if (e.which === 13) { e.preventDefault(); leerFiltros(); cargarCompras(); }
  });

  $('#btnLimpiarFiltros').on('click', function () {
    $('#filtroBusquedaCompra, #filtroDesde, #filtroHasta').val('');
    $('#filtroEstadoCompra').val('');
    leerFiltros();
    cargarCompras();
  });

  $(document).on('click', '#paginacionCompras a', function (e) {
    e.preventDefault();
    var p = parseInt($(this).data('pagina'), 10);
    if (!p || p === listado.pagina) return;
    listado.pagina = p;
    cargarCompras();
  });

  /*---------- PROVEEDORES ----------*/

  function cargarProveedores(alTerminar) {
    if (typeof alTerminar === 'function') pendientesProveedor.push(alTerminar);

    if (proveedoresCargados) {
      vaciarPendientesProveedor();
      return;
    }
    if (cargandoProveedores) return; /* ya hay una peticion en curso */

    cargandoProveedores = true;
    $.ajax({ url: 'ajax/proveedores.ajax.php', method: 'POST', dataType: 'json',
             data: { accion: 'listar', estado: 1, porPagina: 200, orden: 'razon_social' } })
      .done(function (r) {
        var filas = (r && r.datos) || [];
        var $select = $('#selectProveedor').empty().append('<option value="">Seleccione...</option>');
        for (var i = 0; i < filas.length; i++) {
          var p = filas[i];
          $select.append('<option value="' + p.id + '">' +
            escapar(p.razon_social) + ' (' + escapar(p.numero_documento) + ')</option>');
        }
        proveedoresCargados = true;
        cargandoProveedores = false;
        activarBuscadorProveedor();
        vaciarPendientesProveedor();
      })
      .fail(function () {
        cargandoProveedores = false; /* se reintenta en la proxima apertura */
      });
  }

  function vaciarPendientesProveedor() {
    var callbacks = pendientesProveedor;
    pendientesProveedor = [];
    for (var i = 0; i < callbacks.length; i++) callbacks[i]();
  }

  /* Buscador dentro del select de proveedor (Select2, ya cargado global). */
  function activarBuscadorProveedor() {
    var $sel = $('#selectProveedor');
    if (!$sel.length || !$.fn.select2 || $sel.data('select2')) return;

    $sel.select2({
      width: '100%',
      allowClear: true,
      placeholder: 'Seleccione o busque proveedor...',
      language: {
        noResults: function () { return 'Sin coincidencias'; },
        searching: function () { return 'Buscando...'; }
      }
    });
  }

  /*---------- NUEVO PROVEEDOR DESDE LA COMPRA ----------*/

  $('#btnNuevoProveedorCompra').on('click', function () {
    var $form = $('#formNuevoProveedorCompra');
    if (!$form.length) return;
    $form[0].reset();
    $('#proveedorTipoDocN').val('6');
    $form.find('.help-block[data-error]').text('');
    $('#errorProveedorN').text('');
    $('#modalNuevoProveedor').modal('show');
    setTimeout(function () { $('#proveedorDocumentoN').focus(); }, 400);
  });

  /* Busqueda de RUC / DNI con la API (apis.net.pe) */
  if (window.ConsultaDocumento) {
    ConsultaDocumento.vincular({
      boton: '#btnConsultarProveedorN',
      tipo: '#proveedorTipoDocN',
      numero: '#proveedorDocumentoN',
      nombre: '#proveedorRazonSocialN',
      direccion: '#proveedorDireccionN'
    });
  }

  $('#formNuevoProveedorCompra').on('submit', function (e) {
    e.preventDefault();
    var $form = $(this);
    $form.find('.help-block[data-error]').text('');
    $('#errorProveedorN').text('');

    var $btn = $('#btnGuardarProveedorN').prop('disabled', true);

    $.ajax({
      url: 'ajax/proveedores.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: {
        _token: window.CSRF_TOKEN,
        accion: 'crear',
        tipo_documento: $('#proveedorTipoDocN').val(),
        numero_documento: $.trim($('#proveedorDocumentoN').val()),
        razon_social: $.trim($('#proveedorRazonSocialN').val()),
        direccion: $.trim($('#proveedorDireccionN').val()),
        telefono: $.trim($('#proveedorTelefonoN').val()),
        email: $.trim($('#proveedorEmailN').val()),
        estado: 1
      }
    })
      .done(function (r) {
        if (r && r.ok) {
          $('#modalNuevoProveedor').modal('hide');
          alertaExito(r.msg || 'Proveedor registrado.', 1200);
          /* Se recarga el listado y queda seleccionado el nuevo proveedor. */
          proveedoresCargados = false;
          cargarProveedores(function () {
            $('#selectProveedor').val(String(r.id)).trigger('change.select2');
            guardarBorradorLocal();
          });
        } else {
          pintarErrores((r && r.errores) || {}, $form);
          $('#errorProveedorN').text((r && r.msg) || 'Revisa los datos del proveedor.');
        }
      })
      .fail(function (xhr) {
        var rr = respuesta(xhr);
        if (rr.errores) pintarErrores(rr.errores, $form);
        $('#errorProveedorN').text(rr.msg || 'Error de conexión con el servidor.');
      })
      .always(function () {
        $btn.prop('disabled', false);
      });
  });

  /*---------- DETALLE ----------*/

  function recalcular() {
    var total = 0;
    var factor = 1 + (IGV / 100);

    for (var i = 0; i < lineas.length; i++) {
      lineas[i].subtotal = Math.round((lineas[i].cantidad * lineas[i].costo_unitario - lineas[i].descuento) * 100) / 100;
      if (lineas[i].subtotal < 0) lineas[i].subtotal = 0;
      total += lineas[i].subtotal;
    }
    total = Math.round(total * 100) / 100;

    var subtotal = Math.round((total / factor) * 100) / 100;
    var igv = Math.round((total - subtotal) * 100) / 100;

    $('#totSubtotal').text(soles(subtotal));
    $('#totIgv').text(soles(igv));
    $('#totTotal').text(soles(total));
    $('#infoItemsCompra').text(lineas.length + (lineas.length === 1 ? ' producto' : ' productos')
      + ' · ' + 'Total ' + soles(total));

    return { subtotal: subtotal, igv: igv, total: total };
  }

  function pintarDetalle() {
    var $tbody = $('#detalleCompra');

    if (!lineas.length) {
      $tbody.html('<tr id="filaVacia"><td colspan="6" class="text-center text-muted">Sin productos agregados.</td></tr>');
      recalcular();
      guardarBorradorLocal();
      return;
    }

    var html = '';
    for (var i = 0; i < lineas.length; i++) {
      var l = lineas[i];
      html += '<tr>' +
        '<td><strong>' + escapar(l.producto_nombre) + '</strong>' +
          (l.codigo ? '<br><small class="text-muted">' + escapar(l.codigo) + '</small>' : '');

      /* Selector de unidad de compra (si el producto tiene presentaciones).
         La opcion base usa la unidad de medida del producto (NIU, PAQ...). */
      var opcionesPres = l.presentaciones || [];
      var unidad = l.unidad_medida || 'NIU';
      if (opcionesPres.length || l.id_presentacion) {
        var idsListados = {};
        html += '<select class="form-control input-sm" data-linea="' + i +
          '" data-campo="presentacion" style="margin-top:4px" title="Unidad de compra">' +
          '<option value="">' + escapar(unidad) + ' (x1)</option>';
        for (var j = 0; j < opcionesPres.length; j++) {
          var pr = opcionesPres[j];
          idsListados[String(pr.id)] = true;
          var sel = (l.id_presentacion && String(l.id_presentacion) === String(pr.id))
            ? ' selected' : '';
          html += '<option value="' + pr.id + '"' + sel + '>' +
            escapar(String(pr.nombre || '').toUpperCase()) + ' (x' + num(pr.factor, 0) + ')</option>';
        }
        /* La presentacion guardada ya no esta en el catalogo: mostrarla igual */
        if (l.id_presentacion && !idsListados[String(l.id_presentacion)]) {
          html += '<option value="' + l.id_presentacion + '" selected>' +
            escapar(String(l.presentacion_nombre || 'PRESENTACION').toUpperCase()) +
            ' (x' + num(l.factor, 0) + ')</option>';
        }
        html += '</select>';
      } else {
        /* Sin presentaciones: la linea se compra en la unidad del producto */
        html += '<br><small class="text-muted">Unidad: ' + escapar(unidad) + '</small>';
      }

      html += '</td>' +
        '<td><input type="number" class="form-control input-sm text-right" min="0.001" step="0.001" ' +
          'data-linea="' + i + '" data-campo="cantidad" value="' + num(l.cantidad, 3) + '"></td>' +
        '<td><input type="number" class="form-control input-sm text-right" min="0" step="0.01" ' +
          'data-linea="' + i + '" data-campo="costo_unitario" value="' + num(l.costo_unitario, 4) + '"></td>' +
        '<td><input type="number" class="form-control input-sm text-right" min="0" step="0.01" ' +
          'data-linea="' + i + '" data-campo="descuento" value="' + num(l.descuento, 2) + '"></td>' +
        '<td class="text-right text-bold">' + soles(l.subtotal) + '</td>' +
        '<td class="text-center"><button type="button" class="btn btn-xs btn-danger btnQuitarLinea" ' +
          'data-linea="' + i + '" title="Quitar"><i class="fa fa-times"></i></button></td>' +
        '</tr>';
    }
    $tbody.html(html);
    recalcular();
    guardarBorradorLocal();
  }

  $('#detalleCompra').on('input', 'input[data-campo]', function () {
    var i = parseInt($(this).data('linea'), 10);
    var campo = $(this).data('campo');
    if (isNaN(i) || !lineas[i]) return;

    var valor = parseFloat($(this).val());
    if (isNaN(valor) || valor < 0) valor = 0;
    lineas[i][campo] = valor;

    lineas[i].subtotal = Math.round((lineas[i].cantidad * lineas[i].costo_unitario - lineas[i].descuento) * 100) / 100;
    if (lineas[i].subtotal < 0) lineas[i].subtotal = 0;
    $(this).closest('tr').find('td:eq(4)').text(soles(lineas[i].subtotal));
    recalcular();
    guardarBorradorLocal();
  });

  $(document).on('click', '.btnQuitarLinea', function () {
    var i = parseInt($(this).data('linea'), 10);
    if (isNaN(i)) return;
    lineas.splice(i, 1);
    pintarDetalle();
  });

  /* Cambio de unidad de compra (PAQUETE, etc.): convierte cantidad y
     costo unitario proporcionalmente para que el TOTAL no cambie.
     Ej: 2500 hojas x S/0.0252  ->  5 paq x S/12.60  (mismo S/ 63.00) */
  $('#detalleCompra').on('change', 'select[data-campo="presentacion"]', function () {
    var i = parseInt($(this).data('linea'), 10);
    if (isNaN(i) || !lineas[i]) return;
    var l = lineas[i];

    var valor = $(this).val();
    var nuevoId = valor ? parseInt(valor, 10) : null;
    var nuevoFactor = 1;
    var nuevoNombre = '';

    if (nuevoId) {
      var lista = l.presentaciones || [];
      var encontrado = false;
      for (var j = 0; j < lista.length; j++) {
        if (Number(lista[j].id) === nuevoId) {
          nuevoFactor = Number(lista[j].factor) || 1;
          nuevoNombre = String(lista[j].nombre || '');
          encontrado = true;
          break;
        }
      }
      if (!encontrado && Number(l.id_presentacion) === nuevoId) {
        /* Opcion armada con los datos guardados de la linea */
        nuevoFactor = Number(l.factor) || 1;
        nuevoNombre = String(l.presentacion_nombre || '');
        encontrado = true;
      }
      if (!encontrado || nuevoFactor <= 0) return;
    }

    var factorViejo = Number(l.factor) || 1;
    if (nuevoFactor !== factorViejo) {
      l.cantidad = Math.max(0.001,
        Math.round(l.cantidad * (factorViejo / nuevoFactor) * 1000) / 1000);
      l.costo_unitario = Math.round(l.costo_unitario * (nuevoFactor / factorViejo) * 10000) / 10000;
      l.subtotal = Math.round((l.cantidad * l.costo_unitario - l.descuento) * 100) / 100;
      if (l.subtotal < 0) l.subtotal = 0;
    }

    l.id_presentacion = nuevoId;
    l.presentacion_nombre = nuevoId ? nuevoNombre : '';
    l.factor = nuevoId ? nuevoFactor : 1;

    pintarDetalle();
  });

  /*---------- BUSQUEDA DE PRODUCTOS ----------*/

  function cerrarResultados() {
    $('#resultadosProducto').hide().empty();
  }

  function agregarProducto(p) {
    for (var i = 0; i < lineas.length; i++) {
      if (lineas[i].id_producto === p.id) {
        lineas[i].cantidad = Math.round((lineas[i].cantidad + 1) * 1000) / 1000;
        pintarDetalle();
        return;
      }
    }

    lineas.push({
      id_producto: p.id,
      producto_nombre: p.nombre,
      codigo: p.codigo,
      cantidad: 1,
      costo_unitario: Number(p.precio_compra || 0),
      descuento: 0,
      subtotal: 0,
      /* Unidad de compra: por defecto la unidad de medida del producto;
         el select de la linea permite cambiar a PAQUETE, etc. */
      id_presentacion: null,
      presentacion_nombre: '',
      factor: 1,
      presentaciones: p.presentaciones || [],
      unidad_medida: p.unidad_medida || 'NIU'
    });
    pintarDetalle();
  }

  function buscarProductos() {
    var texto = $('#buscarProductoCompra').val();
    if (!texto) {
      cerrarResultados();
      return;
    }

    post({ accion: 'buscarProducto', busqueda: texto, limite: 15 })
      .done(function (r) {
        var $box = $('#resultadosProducto').empty();
        var productos = (r && r.ok && r.productos) || [];

        if (!productos.length) {
          $box.html('<span class="list-group-item text-muted">Sin coincidencias.</span>').show();
          return;
        }

        for (var i = 0; i < productos.length; i++) {
          var p = productos[i];
          $box.append('<button type="button" class="list-group-item btnAgregarProducto" data-id="' + p.id + '">' +
            '<strong>' + escapar(p.nombre) + '</strong> ' +
            '<small class="text-muted">' + escapar(p.codigo) + '</small>' +
            '<span class="pull-right text-bold">' + soles(p.precio_compra) +
            ' · stock ' + num(p.stock, 0) + '</span></button>');
        }
        $box.show();
      })
      .fail(function () { cerrarResultados(); });
  }

  $('#btnBuscarProducto').on('click', function () {
    clearTimeout(temporizadorBusquedaProducto);
    buscarProductos();
  });

  $('#buscarProductoCompra').on('keypress', function (e) {
    if (e.which === 13) {
      e.preventDefault();
      clearTimeout(temporizadorBusquedaProducto);
      buscarProductos();
    }
  }).on('input', function () {
    /* Busca mientras se escribe (igual que en el POS). */
    clearTimeout(temporizadorBusquedaProducto);
    if (!$(this).val()) {
      cerrarResultados();
      return;
    }
    temporizadorBusquedaProducto = setTimeout(buscarProductos, 300);
  });

  $(document).on('click', '.btnAgregarProducto', function () {
    var id = parseInt($(this).data('id'), 10);
    post({ accion: 'buscarProducto', busqueda: $('#buscarProductoCompra').val(), limite: 15 })
      .done(function (r) {
        var productos = (r && r.ok && r.productos) || [];
        for (var i = 0; i < productos.length; i++) {
          if (productos[i].id === id) {
            agregarProducto(productos[i]);
            break;
          }
        }
      });
    $('#buscarProductoCompra').val('');
    cerrarResultados();
  });

  /*---------- PREPARAR FORMULARIO NUEVA / EDITAR ----------*/

  function prepararFormulario(compra) {
    limpiarErrores();
    lineas = [];
    $('#compraId').val(0);
    tokenGuardado = nuevoToken();
    $('#formCompra')[0].reset();
    $('#selectProveedor').trigger('change.select2');
    $('#compraFecha').val((compra && compra.fecha) || $('#compraFecha').val() || new Date().toISOString().substring(0, 10));
    $('#tituloFormularioCompra').text('Registrar compra');
    $('#btnGuardarRegistrar').show();

    if (compra) {
      $('#tituloFormularioCompra').text('Editar compra #' + compra.id);
      $('#compraId').val(compra.id);
      $('#selectProveedor').val(compra.id_proveedor).trigger('change.select2');
      $('#compraFecha').val(String(compra.fecha).substring(0, 10));
      $('#compraTipo').val(compra.tipo_comprobante);
      var partesDocumento = partirNumeroDocumento(compra.numero_comprobante);
      $('#compraSerie').val(partesDocumento.serie);
      $('#compraNumero').val(partesDocumento.numero);
      $('#compraFormaPago').val(compra.forma_pago);
      $('#compraObservaciones').val(compra.observaciones || '');

      for (var i = 0; i < (compra.detalle || []).length; i++) {
        var d = compra.detalle[i];
        lineas.push({
          id_producto: d.id_producto || 0,
          producto_nombre: d.producto_nombre,
          codigo: d.codigo || '',
          cantidad: Number(d.cantidad),
          costo_unitario: Number(d.costo_unitario),
          descuento: Number(d.descuento),
          subtotal: Number(d.subtotal),
          id_presentacion: d.id_presentacion ? Number(d.id_presentacion) : null,
          presentacion_nombre: d.presentacion_nombre || '',
          factor: d.factor ? Number(d.factor) : 1,
          presentaciones: d.presentaciones || [],
          unidad_medida: d.unidad_medida || 'NIU'
        });
      }
      $('#btnGuardarRegistrar').hide();
    }

    cargarProveedores();
    pintarDetalle();
  }

  /* La lista entra a la pagina de formulario (no abre modal). */
  $(document).on('click', '.btnEditarCompra', function () {
    var id = parseInt($(this).data('id'), 10);
    if (id) window.location.href = 'nueva_compra?editar=' + id;
  });

  function initFormulario() {
    var idEditar = Number(window.COMPRAS_EDITAR_ID || 0);

    if (idEditar > 0) {
      post({ accion: 'obtener', id: idEditar })
        .done(function (r) {
          if (r && r.ok && r.compra) prepararFormulario(r.compra);
          else alertaError((r && r.msg) || 'No se pudo cargar la compra.');
        })
        .fail(function (xhr) { alertaError(respuesta(xhr).msg || 'Error de conexion.'); });
      return;
    }

    /* Se lee el borrador ANTES de preparar (preparar limpia el formulario). */
    var borrador = leerBorradorLocal();
    prepararFormulario(null);
    aplicarBorradorLocal(borrador);
  }

  /*---------- PRODUCTO CREADO DESDE EL MODAL COMPARTIDO ----------
     El modal (vistas/js/nuevo_producto.js) se comparte con el POS.
     Aqui el producto nuevo entra al detalle de la compra. */
  window.alCrearProductoRapido = function (id, datos) {
    buscarProductos();

    post({ accion: 'buscarProducto', busqueda: datos.nombre, limite: 15 })
      .done(function (r) {
        var productos = (r && r.ok && r.productos) || [];
        for (var i = 0; i < productos.length; i++) {
          if (Number(productos[i].id) === Number(id)) {
            agregarProducto(productos[i]);
            return;
          }
        }
        agregarProducto({
          id: id,
          nombre: datos.nombre,
          codigo: '',
          precio_compra: 0,
          stock: datos.stock
        });
      });
  };

  /*---------- BORRADOR LOCAL (no pierde datos al salir o refrescar) ----------
     Se guarda en localStorage por usuario. Si el cajon cierra el navegador
     o el usuario va a vender y vuelve, los datos siguen ahi. */
  var CLAVE_BORRADOR = 'nueva_compra_borrador_' + (window.ID_USUARIO || 0);

  function esBorradorLocalActivo() {
    /* Solo en la pagina nueva; al editar una compra existente manda el servidor. */
    return esPaginaFormulario() && Number(window.COMPRAS_EDITAR_ID || 0) === 0;
  }

  function leerBorradorLocal() {
    try {
      var bruto = localStorage.getItem(CLAVE_BORRADOR);
      return bruto ? JSON.parse(bruto) : null;
    } catch (e) {
      return null;
    }
  }

  function descartarBorradorLocal() {
    try { localStorage.removeItem(CLAVE_BORRADOR); } catch (e) { /* sin soporte */ }
    $('#avisoBorradorLocal').hide();
  }

  function guardarBorradorLocal() {
    if (!esBorradorLocalActivo()) return;

    var datos = {
      id_proveedor: $('#selectProveedor').val() || '',
      fecha: $('#compraFecha').val() || '',
      forma_pago: $('#compraFormaPago').val() || '',
      tipo_comprobante: $('#compraTipo').val() || '',
      serie: $.trim($('#compraSerie').val() || ''),
      numero: $.trim($('#compraNumero').val() || ''),
      observaciones: $.trim($('#compraObservaciones').val() || ''),
      detalle: lineas,
      guardado: Date.now()
    };

    var vacio = !datos.id_proveedor && !datos.numero && !datos.serie &&
      !datos.observaciones && !lineas.length;

    try {
      if (vacio) localStorage.removeItem(CLAVE_BORRADOR);
      else localStorage.setItem(CLAVE_BORRADOR, JSON.stringify(datos));
    } catch (e) { /* almacenamiento no disponible */ }
  }

  function aplicarBorradorLocal(borrador) {
    if (!borrador) return;

    var tieneDatos = (borrador.detalle && borrador.detalle.length) ||
      borrador.id_proveedor || borrador.numero || borrador.serie || borrador.observaciones;

    if (!tieneDatos) {
      descartarBorradorLocal();
      return;
    }

    if (borrador.fecha) $('#compraFecha').val(borrador.fecha);
    if (borrador.forma_pago) $('#compraFormaPago').val(borrador.forma_pago);
    if (borrador.tipo_comprobante) $('#compraTipo').val(borrador.tipo_comprobante);
    $('#compraSerie').val(borrador.serie || '');
    $('#compraNumero').val(borrador.numero || '');
    $('#compraObservaciones').val(borrador.observaciones || '');

    lineas = Array.isArray(borrador.detalle) ? borrador.detalle : [];
    pintarDetalle();

    /* El proveedor se confirma cuando el listado ya esta cargado. */
    if (borrador.id_proveedor) {
      var idProveedor = String(borrador.id_proveedor);
      $('#selectProveedor').val(idProveedor).trigger('change.select2');
      cargarProveedores(function () {
        $('#selectProveedor').val(idProveedor).trigger('change.select2');
        guardarBorradorLocal();
      });
    }

    var cuando = borrador.guardado ? new Date(borrador.guardado) : null;
    $('#avisoBorradorLocal').find('.fecha-borrador').text(
      cuando ? ' (guardado el ' + cuando.toLocaleString() + ')' : ''
    );
    $('#avisoBorradorLocal').show();
  }

  $('#formCompra').on('input change', 'input, select', function () {
    guardarBorradorLocal();
  });

  $('#btnCancelarCompra').on('click', function () {
    descartarBorradorLocal();
  });

  $('#btnDescartarBorrador').on('click', function (e) {
    e.preventDefault();
    descartarBorradorLocal();
    prepararFormulario(null);
  });

  /*---------- GUARDAR ----------*/

  /* Token de idempotencia: se genera al abrir el modal y se mantiene
     durante todo el ciclo crear -> registrar, de modo que un doble clic
     o un reintento no cree una segunda compra (y no duplique el stock). */
  function nuevoToken() {
    return 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
  }

  var tokenGuardado = nuevoToken();
  var guardando = false;

  function guardar(registrar) {
    if (guardando) return;
    limpiarErrores();

    if (!lineas.length) {
      $('#formCompra').find('.help-block[data-error="detalle"]').text('Agrega al menos un producto.');
      return;
    }

    var id = parseInt($('#compraId').val(), 10) || 0;
    var totales = recalcular();

    var datos = {
      accion: id > 0 ? 'editar' : 'crear',
      id: id,
      id_proveedor: $('#selectProveedor').val(),
      fecha: $('#compraFecha').val(),
      tipo_comprobante: $('#compraTipo').val(),
      numero_comprobante: componerNumeroDocumento(),
      forma_pago: $('#compraFormaPago').val(),
      observaciones: $('#compraObservaciones').val(),
      subtotal: totales.subtotal,
      igv: totales.igv,
      total: totales.total,
      detalle: JSON.stringify(lineas)
    };

    if (id <= 0) datos.token = tokenGuardado;

    var $boton = registrar ? $('#btnGuardarRegistrar') : $('#btnGuardarBorrador');
    $boton.prop('disabled', true);
    guardando = true;

    post(datos)
      .done(function (r) {
        if (r && r.ok) {
          var idGuardado = r.id;
          /* La compra ya existe: se recuerda el id para no volver a crearla. */
          $('#compraId').val(idGuardado);
          if (registrar) {
            /* El boton se rehabilita solo cuando termine el registro,
               para que un doble clic no cree una segunda compra. */
            registrarCompra(idGuardado).always(function () {
              $boton.prop('disabled', false);
              guardando = false;
            });
          } else if (esPaginaFormulario()) {
            /* En la pagina se vuelve al historial al guardar. */
            descartarBorradorLocal();
            alertaExito(r.msg || 'Compra guardada.', 1200).then(function () {
              window.location.href = 'compras';
            });
            $boton.prop('disabled', false);
            guardando = false;
          } else {
            alertaExito(r.msg || 'Compra guardada.', 1200);
            refrescarListado();
            $boton.prop('disabled', false);
            guardando = false;
          }
        } else {
          pintarErrores((r && r.errores) || {}, $('#formCompra'));
          alertaError((r && r.msg) || 'Revisa los datos de la compra.');
          $boton.prop('disabled', false);
          guardando = false;
        }
      })
      .fail(function (xhr) {
        var rr = respuesta(xhr);
        if (rr.errores) pintarErrores(rr.errores, $('#formCompra'));
        alertaError(rr.msg || 'Error de conexion con el servidor.');
        $boton.prop('disabled', false);
        guardando = false;
      });
  }

  function registrarCompra(id) {
    return post({ accion: 'registrar', id: id })
      .done(function (r) {
        if (r && r.ok) {
          if (esPaginaFormulario()) {
            /* Se registro desde la pagina: se vuelve al historial. */
            descartarBorradorLocal();
            alertaExito(r.msg || 'Compra registrada.', 1400).then(function () {
              window.location.href = 'compras';
            });
          } else {
            alertaExito(r.msg || 'Compra registrada.', 1400);
            refrescarListado();
          }
        } else {
          alertaError((r && r.msg) || 'No se pudo registrar la compra.');
          refrescarListado();
        }
      })
      .fail(function (xhr) {
        alertaError(respuesta(xhr).msg || 'Error de conexion con el servidor.');
      });
  }

  $('#formCompra').on('submit', function (e) { e.preventDefault(); guardar(false); });
  $('#btnGuardarRegistrar').on('click', function () { guardar(true); });

  /*---------- VER ----------*/

  $(document).on('click', '.btnVerCompra', function () {
    var id = parseInt($(this).data('id'), 10);

    post({ accion: 'obtener', id: id })
      .done(function (r) {
        if (!r || !r.ok) { alertaError((r && r.msg) || 'No se pudo cargar la compra.'); return; }

        var c = r.compra;
        var clase = ESTADOS[c.estado] || 'label-default';
        var html = '';

        html += '<div class="row">' +
          '<div class="col-md-6">' +
            '<p><strong>Proveedor:</strong> ' + escapar(c.proveedor) + '<br>' +
            '<small>RUC/DNI: ' + escapar(c.proveedor_documento) + '</small></p>' +
            '<p><strong>Dirección:</strong> ' + (escapar(c.proveedor_direccion) || '—') + '</p>' +
          '</div>' +
          '<div class="col-md-6">' +
            '<p><strong>Documento:</strong> ' + escapar(c.tipo_comprobante) +
              (c.numero_comprobante ? ' ' + escapar(c.numero_comprobante) : ' (sin número)') + '</p>' +
            '<p><strong>Fecha:</strong> ' + escapar(String(c.fecha).substring(0, 10)) + '</p>' +
            '<p><strong>Forma de pago:</strong> ' + escapar(c.forma_pago) + '</p>' +
            '<p><strong>Estado:</strong> <span class="label ' + clase + '">' + escapar(c.estado) + '</span></p>' +
            '<p><strong>Responsable:</strong> ' + escapar(c.responsable) + '</p>' +
          '</div>' +
        '</div>';

        if (c.observaciones) {
          html += '<p><strong>Observaciones:</strong> ' + escapar(c.observaciones) + '</p>';
        }

        html += '<div class="table-responsive"><table class="table table-bordered table-condensed">' +
          '<thead><tr><th>Producto</th><th class="text-right">Cant.</th>' +
          '<th class="text-right">Costo</th><th class="text-right">Desc.</th>' +
          '<th class="text-right">Importe</th></tr></thead><tbody>';

        for (var i = 0; i < (c.detalle || []).length; i++) {
          var d = c.detalle[i];
          html += '<tr><td>' + escapar(d.producto_nombre) +
            (d.presentacion_nombre
              ? ' <span class="label label-info">' + escapar(d.presentacion_nombre) + '</span>'
              : '') + '</td>' +
            '<td class="text-right">' + num(d.cantidad, 3) + '</td>' +
            '<td class="text-right">' + soles(d.costo_unitario) + '</td>' +
            '<td class="text-right">' + soles(d.descuento) + '</td>' +
            '<td class="text-right">' + soles(d.subtotal) + '</td></tr>';
        }

        html += '</tbody></table></div>' +
          '<table class="table table-condensed text-right"><tr><td>Subtotal</td><td>' + soles(c.subtotal) + '</td></tr>' +
          '<tr><td>IGV</td><td>' + soles(c.igv) + '</td></tr>' +
          '<tr><td class="text-bold">TOTAL</td><td class="text-bold text-green">' + soles(c.total) + '</td></tr></table>';

        /* Cuentas por pagar: saldo y pagos de compras a credito */
        if (c.forma_pago === 'CREDITO' && c.estado === 'REGISTRADA') {
          var saldoC = Number(c.saldo) || 0;
          html += '<div class="alert alert-' + (saldoC > 0 ? 'warning' : 'success') + '" style="margin-top:8px;margin-bottom:8px">' +
            '<strong>Saldo pendiente:</strong> ' + soles(saldoC) +
            (saldoC > 0
              ? (window.tienePerfilCompras
                ? ' <button type="button" class="btn btn-xs btn-success btnPagarCompra pull-right" ' +
                  'data-id="' + c.id + '" data-saldo="' + saldoC + '">' +
                  '<i class="fa fa-money"></i> Registrar pago</button>'
                : '')
              : ' <i class="fa fa-check"></i> Pagada') +
            '</div>';
        }

        var pagos = c.pagos || [];
        if (pagos.length) {
          html += '<table class="table table-bordered table-condensed">' +
            '<thead><tr><th>Fecha</th><th>Método</th><th>Referencia</th>' +
            '<th class="text-right">Monto</th></tr></thead><tbody>';
          for (var pg = 0; pg < pagos.length; pg++) {
            var pago = pagos[pg];
            html += '<tr><td>' + escapar(String(pago.fecha).substring(0, 10)) + '</td>' +
              '<td>' + escapar(pago.metodo) + '</td>' +
              '<td>' + (escapar(pago.referencia || '—')) + '</td>' +
              '<td class="text-right">' + soles(pago.monto) + '</td></tr>';
          }
          html += '</tbody></table>';
        }

        $('#cuerpoVerCompra').html(html);
        $('#modalVerCompra').modal('show');
      })
      .fail(function (xhr) { alertaError(respuesta(xhr).msg || 'Error de conexion.'); });
  });

  /*---------- PAGO DE COMPRA A CREDITO ----------*/

  $(document).on('click', '.btnPagarCompra', function () {
    var id = parseInt($(this).data('id'), 10);
    var saldo = Number($(this).data('saldo')) || 0;
    if (!id || saldo <= 0) return;

    $('#pagarCompraId').val(id);
    $('#pagarCompraRef').text('#' + id);
    $('#pagarCompraSaldo').text(soles(saldo));
    $('#pagoCompraFecha').val(new Date().toISOString().substring(0, 10));
    $('#pagoCompraMonto').val(saldo.toFixed(2));
    $('#pagoCompraMetodo').val('EFECTIVO');
    $('#pagoCompraReferencia').val('');
    $('#pagoCompraError').text('');
    $('#modalPagarCompra').modal('show');
  });

  $('#formPagarCompra').on('submit', function (e) {
    e.preventDefault();
    var $btn = $('#btnConfirmarPagoCompra').prop('disabled', true);
    $('#pagoCompraError').text('');

    post({
      accion: 'pago',
      id: $('#pagarCompraId').val(),
      fecha: $('#pagoCompraFecha').val(),
      monto: $('#pagoCompraMonto').val(),
      metodo: $('#pagoCompraMetodo').val(),
      referencia: $('#pagoCompraReferencia').val()
    })
      .done(function (r) {
        if (!r || !r.ok) {
          var errs = (r && r.errores) || {};
          $('#pagoCompraError').text(errs.monto || errs.fecha ||
            (r && r.msg) || 'No se pudo registrar el pago.');
          return;
        }
        $('#modalPagarCompra').modal('hide');
        alertaExito(r.msg || 'Pago registrado.', 1600);
        cargarCompras();
        cargarResumen();
      })
      .fail(function (xhr) {
        var d = respuesta(xhr);
        var errs = d.errores || {};
        $('#pagoCompraError').text(errs.monto || errs.fecha ||
          d.msg || 'Error de conexion con el servidor.');
      })
      .always(function () { $btn.prop('disabled', false); });
  });

  /*---------- REGISTRAR DESDE LA LISTA ----------*/

  $(document).on('click', '.btnRegistrarCompra', function () {
    var id = parseInt($(this).data('id'), 10);

    alertaConfirmar(
      'Registrar compra',
      'Se incrementará el inventario con los productos de esta compra.',
      'Sí, registrar'
    ).then(function (resultado) {
      if (!resultado || !resultado.isConfirmed) return;
      registrarCompra(id);
    });
  });

  /*---------- ELIMINAR BORRADOR ----------*/

  $(document).on('click', '.btnEliminarCompra', function () {
    var id = parseInt($(this).data('id'), 10);

    alertaConfirmar('Eliminar borrador', 'Esta acción no se puede deshacer.', 'Sí, eliminar')
      .then(function (resultado) {
        if (!resultado || !resultado.isConfirmed) return;

        post({ accion: 'eliminar', id: id })
          .done(function (r) {
            if (r && r.ok) {
              alertaExito(r.msg || 'Borrador eliminado.', 1200);
              refrescarListado();
            } else {
              alertaError((r && r.msg) || 'No se pudo eliminar.');
            }
          })
          .fail(function (xhr) { alertaError(respuesta(xhr).msg || 'Error de conexion.'); });
      });
  });

  /*---------- ANULAR ----------*/

  $(document).on('click', '.btnAnularCompra', function () {
    limpiarErrores();
    $('#anularCompraId').val(parseInt($(this).data('id'), 10));
    $('#motivoAnulacion').val('');
    $('#modalAnularCompra').modal('show');
    setTimeout(function () { $('#motivoAnulacion').focus(); }, 400);
  });

  $('#formAnularCompra').on('submit', function (e) {
    e.preventDefault();
    limpiarErrores();

    var $btn = $('#btnConfirmarAnulacion').prop('disabled', true).text('Anulando...');

    post({ accion: 'anular', id: $('#anularCompraId').val(), motivo: $('#motivoAnulacion').val() })
      .done(function (r) {
        if (r && r.ok) {
          $('#modalAnularCompra').modal('hide');
          alertaExito(r.msg || 'Compra anulada.', 1400);
          refrescarListado();
        } else {
          pintarErrores((r && r.errores) || {}, $('#formAnularCompra'));
          alertaError((r && r.msg) || 'No se pudo anular la compra.');
        }
      })
      .fail(function (xhr) {
        var rr = respuesta(xhr);
        pintarErrores(rr.errores, $('#formAnularCompra'));
        alertaError(rr.msg || 'Error de conexion con el servidor.');
      })
      .always(function () {
        $btn.prop('disabled', false).text('Anular compra');
      });
  });

  /*---------- INICIO ----------*/

  if ($tabla.length) {
    cargarCompras();
    cargarResumen();
  }

  if ($formulario.length) {
    initFormulario();
  }
})();
