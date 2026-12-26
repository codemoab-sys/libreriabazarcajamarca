/* ALERTAS */
function prepararImagenProducto(archivo) {
  var maxBytes = 2 * 1024 * 1024;
  var maxLado = 1080;
  var formatos = /^image\/(jpeg|png|webp)$/;

  if (!archivo) {
    return Promise.reject(new Error('No se recibió ninguna imagen.'));
  }
  if (archivo.type && !formatos.test(archivo.type)) {
    return Promise.reject(new Error('Formato no permitido. Usa JPG, PNG o WebP.'));
  }
  if (archivo.size <= maxBytes) {
    return Promise.resolve(archivo);
  }

  function decodificar() {
    return new Promise(function (resolve, reject) {
      function usarElementoImagen() {
        var url = URL.createObjectURL(archivo);
        var imagen = new Image();
        imagen.onload = function () {
          URL.revokeObjectURL(url);
          resolve({ imagen: imagen, ancho: imagen.naturalWidth, alto: imagen.naturalHeight });
        };
        imagen.onerror = function () {
          URL.revokeObjectURL(url);
          reject(new Error('No se pudo leer la imagen.'));
        };
        imagen.src = url;
      }

      if (typeof window.createImageBitmap === 'function') {
        window.createImageBitmap(archivo).then(function (bitmap) {
          resolve({ imagen: bitmap, ancho: bitmap.width, alto: bitmap.height });
        }).catch(usarElementoImagen);
      } else {
        usarElementoImagen();
      }
    });
  }

  return decodificar().then(function (origen) {
    return new Promise(function (resolve, reject) {
      var ladoMayor = Math.max(origen.ancho, origen.alto);
      if (!ladoMayor) {
        if (typeof origen.imagen.close === 'function') origen.imagen.close();
        reject(new Error('La imagen no tiene dimensiones válidas.'));
        return;
      }

      var escala = Math.min(1, maxLado / ladoMayor);
      var ancho = Math.max(1, Math.round(origen.ancho * escala));
      var alto = Math.max(1, Math.round(origen.alto * escala));
      var calidades = [0.94, 0.90, 0.86, 0.82];
      var indiceCalidad = 0;
      var tipo = 'image/jpeg';
      var canvas = document.createElement('canvas');
      var terminado = false;

      function finalizar(error, archivoPreparado) {
        if (terminado) return;
        terminado = true;
        if (typeof origen.imagen.close === 'function') origen.imagen.close();
        if (error) reject(error);
        else resolve(archivoPreparado);
      }

      function dibujar() {
        canvas.width = ancho;
        canvas.height = alto;
        var contexto = canvas.getContext('2d');
        if (!contexto) throw new Error('No se pudo preparar la imagen.');
        contexto.fillStyle = '#fff';
        contexto.fillRect(0, 0, ancho, alto);
        contexto.drawImage(origen.imagen, 0, 0, ancho, alto);
      }

      function codificar() {
        try {
          canvas.toBlob(function (blob) {
            if (!blob) {
              finalizar(new Error('No se pudo comprimir la imagen.'));
              return;
            }
            if (blob.size <= maxBytes) {
              try {
                var base = (archivo.name || 'imagen').replace(/\.[^.]+$/, '') || 'imagen';
                finalizar(null, new File([blob], base + '.jpg', {
                  type: tipo,
                  lastModified: Date.now()
                }));
              } catch (error) {
                finalizar(error);
              }
              return;
            }
            if (indiceCalidad < calidades.length - 1) {
              indiceCalidad++;
            } else {
              var ladoActual = Math.max(ancho, alto);
              if (ladoActual <= 540) {
                finalizar(new Error('No se pudo reducir la imagen al tamaño permitido.'));
                return;
              }
              var nuevoLado = Math.max(540, Math.floor(ladoActual * 0.85));
              var factor = nuevoLado / ladoActual;
              ancho = Math.max(1, Math.round(ancho * factor));
              alto = Math.max(1, Math.round(alto * factor));
              indiceCalidad = 0;
              try {
                dibujar();
              } catch (error) {
                finalizar(error);
                return;
              }
            }
            codificar();
          }, tipo, calidades[indiceCalidad]);
        } catch (error) {
          finalizar(error);
        }
      }

      try {
        dibujar();
        codificar();
      } catch (error) {
        finalizar(error);
      }
    });
  });
}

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
