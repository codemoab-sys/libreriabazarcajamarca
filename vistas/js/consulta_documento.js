/*=============================================
CONSULTA GLOBAL DE DNI / RUC (apis.net.pe)
Uso: ConsultaDocumento.consultar('RUC', '2012...') -> promesa
     ConsultaDocumento.vincular({ form, tipo, numero, nombre, direccion, ubigeo, boton })
=============================================*/
(function (w, $) {
  'use strict';

  function consultar(tipo, numero) {
    return $.ajax({
      url: 'ajax/consulta_documento.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'consultar', tipo: tipo, numero: numero, _token: w.CSRF_TOKEN }
    });
  }

  function mensaje(xhr) {
    var r = xhr && xhr.responseJSON;
    return (r && r.msg) || 'Error de conexión con el servidor.';
  }

  /* Direccion completa: calle + distrito - provincia - departamento.
     La API devuelve la calle en `direccion` y el resto en `ubicacion`. */
  function direccionCompleta(d) {
    var partes = [d.direccion, d.ubicacion].filter(function (p) {
      p = String(p === null || p === undefined ? '' : p).trim();
      return p !== '' && p !== '-';
    });
    return partes.join(' - ');
  }

  function vincular(c) {
    var $btn = $(c.boton);
    if (!$btn.length) return;

    $btn.on('click', function () {
      var tipo = $(c.tipo).val();
      var numero = $.trim($(c.numero).val());

      if (tipo !== '1' && tipo !== '6') {
        alertaError('Elige tipo DNI o RUC para consultar.');
        return;
      }
      if (!numero) {
        $(c.numero).trigger('focus');
        return;
      }

      var html = $btn.html();
      $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

      consultar(tipo, numero).done(function (r) {
        var d = r && r.datos;
        if (!r || !r.ok || !d) {
          alertaError((r && r.msg) || 'No se encontraron datos.');
          return;
        }
        $(c.nombre).val(d.nombre);
        if (c.direccion) $(c.direccion).val(direccionCompleta(d));
        if (c.ubigeo) $(c.ubigeo).val(d.ubigeo);
        if (typeof c.alCompletar === 'function') c.alCompletar(d);
      }).fail(function (xhr) {
        alertaError(mensaje(xhr));
      }).always(function () {
        $btn.prop('disabled', false).html(html);
      });
    });
  }

  w.ConsultaDocumento = { consultar: consultar, vincular: vincular };
})(window, jQuery);
