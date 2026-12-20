/* ALERTAS */
function alerta(title, icon, timer) {
  var opts = { title: title, icon: icon || 'success' };
  if (timer) { opts.timer = timer; opts.showConfirmButton = false; }
  return Swal.fire(opts);
}

function alertaExito(title, timer) {
  return alerta(title, 'success', timer || 1500);
}

function alertaError(title) {
  return alerta(title, 'error');
}

function alertaAdvertencia(title) {
  return alerta(title, 'warning');
}

/* Confirmacion reutilizable.

   Dos formas de uso:
     alertaConfirmar(titulo, texto, callback)            -> devuelve la promesa
     alertaConfirmar(titulo, texto, 'Si, eliminar', cb)  -> etiqueta del boton

   Siempre devuelve la promesa de SweetAlert2 para poder encadenar .then(). */
function alertaConfirmar(title, text, opcion, callback) {
  var confirmText = 'Sí';
  if (typeof opcion === 'function') {
    callback = opcion;
  } else if (typeof opcion === 'string' && opcion !== '') {
    confirmText = opcion;
  }

  return Swal.fire({
    title: title,
    text: text,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#d33',
    cancelButtonColor: '#6c757d',
    confirmButtonText: confirmText,
    cancelButtonText: 'Cancelar'
  }).then(function (result) {
    if (result.isConfirmed && typeof callback === 'function') callback(result);
    return result;
  });
}

/* PLUGIN DATATABLE */
function initDataTable(selector, columnFilters) {
  var columns = [];
  $(selector + ' thead th').each(function () {
    columns.push({ title: $(this).text() });
  });

  var table = $(selector).DataTable({
    columns: columns,
    language: { url: '//cdn.datatables.net/plug-ins/1.10.25/i18n/Spanish.json' },
    paging: true,
    searching: true,
    ordering: true,
    info: true,
    lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Todos']],
    dom: "<'row'<'col-sm-12'<'dt-toolbar'lBf>>>" +
         "<'row'<'col-sm-12'tr>>" +
         "<'row'<'col-sm-5'i><'col-sm-7'p>>",
    buttons: [
      { extend: 'copy', text: '<i class="fa fa-copy"></i>', className: 'btn-xs', titleAttr: 'Copiar' },
      { extend: 'excel', text: '<i class="fa fa-file-excel-o"></i>', className: 'btn-xs', titleAttr: 'Excel' },
      { extend: 'pdf', text: '<i class="fa fa-file-pdf-o"></i>', className: 'btn-xs', titleAttr: 'PDF' },
      { extend: 'print', text: '<i class="fa fa-print"></i>', className: 'btn-xs', titleAttr: 'Imprimir' },
      { extend: 'colvis', text: '<i class="fa fa-eye"></i>', className: 'btn-xs', titleAttr: 'Columnas' }
    ]
  });

  if (columnFilters) {
    Object.keys(columnFilters).forEach(function (col) {
      $(columnFilters[col]).on('keyup change', function () {
        table.column(parseInt(col)).search($(this).val()).draw();
      });
    });
  }

  return table;
}

/* INPUTS NUMERICOS: la rueda del mouse NUNCA debe cambiar el valor
   (evita saltos accidentales de precio, cantidad, descuento, etc.).
   El valor solo cambia escribiendo o con las flechas del teclado.
   Se usa listener nativo con passive:false porque Chrome ignora
   preventDefault en listeners de wheel agregados como passive. */
document.addEventListener('wheel', function (e) {
  var el = e.target;
  if (el && el.tagName === 'INPUT' && el.type === 'number') {
    e.preventDefault();
  }
}, { passive: false });

/* UNIDADES DE MEDIDA (guia NubeFact: 2 a 5 caracteres; NIU = producto,
   ZZ = servicio). Devuelve las <option> para selects de unidad. */
function opcionesUnidadMedida(seleccionada) {
  var unidades = [
    ['NIU', 'NIU - Unidad (producto)'],
    ['ZZ', 'ZZ - Servicio'],
    ['KG', 'KG - Kilogramo'],
    ['GR', 'GR - Gramo'],
    ['L', 'L - Litro'],
    ['ML', 'ML - Mililitro'],
    ['CJA', 'CJA - Caja'],
    ['PAQ', 'PAQ - Paquete'],
    ['BOLSA', 'BOLSA - Bolsa'],
    ['DOC', 'DOC - Docena'],
    ['BOT', 'BOT - Botella'],
    ['UND', 'UND - Unidad (varia)'],
    ['GL', 'GL - Galón']
  ];
  var sel = String(seleccionada || 'NIU');
  var html = '';
  for (var i = 0; i < unidades.length; i++) {
    html += '<option value="' + unidades[i][0] + '"' +
      (unidades[i][0] === sel ? ' selected' : '') + '>' +
      unidades[i][1] + '</option>';
  }
  return html;
}
