(function () {
  var visorNubeFact = document.getElementById('visorComprobanteNubeFact');
  if (!visorNubeFact) return;

  var botonesArchivoNubeFact = document.querySelectorAll('.btn-archivo-nubefact');
  Array.prototype.forEach.call(botonesArchivoNubeFact, function (boton) {
    boton.addEventListener('click', function () {
      var url = new URL('index.php', window.location.href);
      url.searchParams.set('ruta', 'ticket_pdf');
      url.searchParams.set('id', visorNubeFact.getAttribute('data-id-venta'));
      url.searchParams.set('archivo', boton.getAttribute('data-archivo') || 'pdf');
      visorNubeFact.src = url.href;
    });
  });
})();
