<?php

$idVenta = (int)($_GET["id"] ?? 0);
$csrf = tokenCSRF();
$respuesta = ControladorPOS::ctrTicket($idVenta);

if (!$respuesta["ok"]) {
    echo '<div class="content-wrapper"><section class="content">
            <div class="callout callout-danger">
                <h4>Ticket no disponible</h4>
                <p>' . h($respuesta["msg"]) . '</p>
                <p><a href="pos" class="btn btn-default btn-sm"><i class="fa fa-arrow-left"></i> Volver al POS</a></p>
            </div>
          </section></div>';
    return;
}

$venta = $respuesta["venta"];
$empresa = $respuesta["empresa"];
$ticket = $venta["ticket"];
$numero = str_pad((int)$ticket["numero"], 6, "0", STR_PAD_LEFT);
$comprobante = $venta["comprobante"] ?? null;
$tipoVenta = strtoupper((string)($venta["tipo_comprobante"] ?? "NOTA"));
$esComprobanteElectronico = in_array($tipoVenta, ["BOLETA", "FACTURA"], true);
$validarUrlApi = function ($url) {
    $url = trim((string)$url);
    $esquema = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    return filter_var($url, FILTER_VALIDATE_URL)
        && in_array($esquema, ["http", "https"], true)
        ? $url : "";
};
$urlPdfNubeFact = "";
if ($esComprobanteElectronico) {
    $urlPdfNubeFact = $validarUrlApi($comprobante["enlace_del_pdf"] ?? "");
    if ($urlPdfNubeFact === "") {
        $enlaceNubeFact = $validarUrlApi($comprobante["enlace"] ?? "");
        if ($enlaceNubeFact !== "") {
            $posicionParametros = strcspn($enlaceNubeFact, "?#");
            $rutaNubeFact = substr($enlaceNubeFact, 0, $posicionParametros);
            if (!preg_match('/\.pdf$/i', $rutaNubeFact)) {
                $rutaNubeFact .= ".pdf";
            }
            $urlPdfNubeFact = $validarUrlApi(
                $rutaNubeFact . substr($enlaceNubeFact, $posicionParametros)
            );
        }
    }
}
$urlXmlNubeFact = $esComprobanteElectronico
    ? $validarUrlApi(is_array($comprobante) ? ($comprobante["enlace_del_xml"] ?? "") : "") : "";
$urlCdrNubeFact = $esComprobanteElectronico
    ? $validarUrlApi(is_array($comprobante) ? ($comprobante["enlace_del_cdr"] ?? "") : "") : "";
$tipoDocumentoWhatsApp = "nota de venta";
$urlWhatsApp = "";
if ($esComprobanteElectronico && is_array($comprobante)) {
    $tipoDocumentoWhatsApp = $tipoVenta === "FACTURA" ? "factura electronica" : "boleta electronica";
    $urlComprobante = $urlPdfNubeFact ?: $validarUrlApi($comprobante["enlace"] ?? "");
    if ($comprobante["estado"] === "EMITIDA" && $urlComprobante !== "") {
        $urlWhatsApp = $urlComprobante;
    }
}
$tituloDocumento = !$esComprobanteElectronico
    ? "Ticket interno"
    : ($tipoVenta === "FACTURA" ? "Factura electrónica" : "Boleta electrónica");
$numeroDocumento = $esComprobanteElectronico && is_array($comprobante)
    ? $comprobante["serie"] . "-" . (int)$comprobante["numero"]
    : ($esComprobanteElectronico ? "Pendiente de emisión" : $venta["codigo"]);
?>

<style>
.swal-whatsapp-20px .swal2-html-container,
.swal-whatsapp-20px .swal2-input {
    font-size: 20px !important;
}
.swal-whatsapp-20px .swal2-title {
    font-size: 18px !important;
}
.swal-whatsapp-20px .swal2-styled {
    font-size: 18px !important;
}
.content .text-center.no-print .btn {
    font-size: 18px;
}
@media print {
    .main-header, .main-sidebar, .content-header, .main-footer, .no-print { display: none !important; }
    .content-wrapper { margin-left: 0 !important; }
    body { background: #fff !important; }
}
.ticket-impresion {
    width: 300px; margin: 20px auto; padding: 12px;
    border: 1px dashed #999; font-family: "Courier New", monospace; font-size: 14px; color: #000;
    background: #fff;
}
.ticket-impresion h4 { text-align: center; margin: 4px 0; }
.ticket-impresion .centro { text-align: center; }
.ticket-impresion table { width: 100%; border-collapse: collapse; }
.ticket-impresion td { padding: 1px 0; vertical-align: top; }
.ticket-impresion .der { text-align: right; }
.ticket-impresion hr { border-top: 1px dashed #000; margin: 6px 0; }
.pdf-nubefact {
    width: 100%; height: calc(100vh - 230px); min-height: 600px;
    border: 1px solid #ccc; background: #fff;
}
@media (max-width: 767px) {
    .pdf-nubefact { height: 75vh; min-height: 480px; }
}
</style>

<div class="content-wrapper">
    <section class="content-header no-print">
        <h1><?= h($tituloDocumento) ?> <small><?= h($numeroDocumento) ?></small></h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li><a href="pos">Punto de venta</a></li>
            <li class="active">Ticket</li>
        </ol>
    </section>

    <section class="content">

        <div class="text-center no-print" style="margin-bottom:12px">
            <?php if ($esComprobanteElectronico): ?>
                <?php if ($urlPdfNubeFact !== ""): ?>
                <button type="button" class="btn btn-primary btn-archivo-nubefact"
                    data-archivo="pdf">
                    <i class="fa fa-file-pdf-o"></i> Ver PDF aquí
                </button>
                <?php endif; ?>
                <?php if ($urlXmlNubeFact !== ""): ?>
                <button type="button" class="btn btn-success btn-archivo-nubefact"
                    data-archivo="xml">
                    <i class="fa fa-file-code-o"></i> Ver XML aquí
                </button>
                <?php endif; ?>
                <?php if ($urlCdrNubeFact !== ""): ?>
                <a href="index.php?ruta=ticket_pdf&amp;id=<?= (int)$idVenta ?>&amp;archivo=cdr"
                    class="btn btn-info">
                    <i class="fa fa-file-archive-o"></i> Descargar CDR
                </a>
                <?php endif; ?>
            <?php else: ?>
            <button type="button" class="btn btn-primary" id="btnImprimirTicket">
                <i class="fa fa-print"></i> Imprimir ticket
            </button>
            <a href="index.php?ruta=ticket_pdf&amp;id=<?= (int)$idVenta ?>" target="_blank"
                class="btn btn-default" id="btnPdfTicket">
                <i class="fa fa-file-pdf-o"></i> Descargar PDF
            </a>
            <?php endif; ?>
            <?php if (!$esComprobanteElectronico || $urlWhatsApp !== ""): ?>
            <button type="button" class="btn btn-success" id="btnEnviarWhatsApp"
                data-url="<?= h($urlWhatsApp) ?>"
                data-tipo="<?= h($tipoDocumentoWhatsApp) ?>"
                data-ticket-token="<?= h($ticket["token_compartir"] ?? "") ?>">
                <i class="fa fa-whatsapp"></i> Enviar a WhatsApp
            </button>
            <?php endif; ?>
            <a href="pos" class="btn btn-default"><i class="fa fa-arrow-left"></i> Volver al POS</a>
        </div>

        <?php if ($esComprobanteElectronico): ?>
            <?php if (is_array($comprobante) && $comprobante["estado"] === "RECHAZADA"): ?>
            <div class="callout callout-danger">
                El comprobante fue rechazado por SUNAT. El PDF de NubeFact no lo convierte en válido.
            </div>
            <?php elseif (is_array($comprobante) && $comprobante["estado"] === "PENDIENTE"): ?>
            <div class="callout callout-warning">
                El comprobante sigue pendiente de respuesta de SUNAT.
            </div>
            <?php endif; ?>

            <?php $archivoInicialNubeFact = $urlPdfNubeFact !== "" ? "pdf" : ($urlXmlNubeFact !== "" ? "xml" : ""); ?>
            <?php if ($archivoInicialNubeFact !== ""): ?>
            <iframe class="pdf-nubefact" id="visorComprobanteNubeFact"
                data-id-venta="<?= (int)$idVenta ?>"
                src="index.php?ruta=ticket_pdf&amp;id=<?= (int)$idVenta ?>&amp;archivo=<?= h($archivoInicialNubeFact) ?>"
                title="<?= h($tituloDocumento) ?> <?= h($numeroDocumento) ?>"
                referrerpolicy="no-referrer"></iframe>
            <?php else: ?>
            <div class="callout callout-warning">
                <h4><?= is_array($comprobante) ? "PDF de NubeFact no disponible" : "Comprobante electrónico pendiente" ?></h4>
                <p><?= is_array($comprobante)
                    ? "NubeFact no devolvió un enlace PDF para este comprobante."
                    : "La venta fue seleccionada como " . strtolower($tituloDocumento) . ", pero todavía no tiene un comprobante registrado en NubeFact." ?>
                    No se generará un ticket interno en su lugar.</p>
                <p>Consulta el comprobante en el módulo <a href="comprobantes">Comprobantes</a>.</p>
            </div>
            <?php endif; ?>
        <?php else: ?>
        <div class="ticket-impresion">
            <?php $logoTicket = ControladorConfiguracion::ctrRutaImagenMarca("logo"); ?>
            <?php if ($logoTicket !== ""): ?>
            <div class="centro" style="margin-bottom:6px">
                <img src="<?= versionarRecurso($logoTicket) ?>" alt="Logo"
                    style="max-width:180px;max-height:80px">
            </div>
            <?php endif; ?>
            <h4><?= h($empresa["razon_social"]) ?></h4>
            <?php if ($empresa["ruc"] !== ""): ?>
            <div class="centro">RUC: <?= h($empresa["ruc"]) ?></div>
            <?php endif; ?>
            <?php if ($empresa["domicilio"] !== ""): ?>
            <div class="centro"><?= h($empresa["domicilio"]) ?></div>
            <?php endif; ?>
            <?php if ($empresa["telefono"] !== ""): ?>
            <div class="centro">Tel: <?= h($empresa["telefono"]) ?></div>
            <?php endif; ?>

            <hr>

            <div class="centro"><strong>TICKET INTERNO</strong></div>
            <div class="centro"><?= h($ticket["serie"] . "-" . $numero) ?></div>
            <div class="centro">Fecha: <?= h(date("d/m/Y H:i", strtotime($venta["fecha"]))) ?></div>
            <div class="centro">Cajero: <?= h($venta["usuario"]) ?></div>

            <hr>

            <table>
                <tr>
                    <td>Cliente</td>
                    <td class="der"><?= h($venta["cliente"]) ?></td>
                </tr>
                <?php if ($venta["cliente_documento"] && $venta["cliente_documento"] !== "00000000"): ?>
                <tr>
                    <td>Doc.</td>
                    <td class="der"><?= h($venta["cliente_documento"]) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td>Venta</td>
                    <td class="der"><?= h($venta["codigo"]) ?></td>
                </tr>
            </table>

            <hr>

            <table>
                <thead>
                    <tr>
                        <th style="text-align:left">Cant. Producto</th>
                        <th class="der">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($venta["detalle"] as $linea): ?>
                    <tr>
                        <td>
                            <?= rtrim(rtrim(number_format((float)$linea["cantidad"], 3, ".", ""), "0"), ".") ?>
                            x <?= h($linea["producto_nombre"]) ?><?= !empty($linea["presentacion_nombre"])
                                ? " <strong>(" . h($linea["presentacion_nombre"]) . ")</strong>" : "" ?><br>
                            <small><?= number_format((float)$linea["precio_unitario"], 2) ?> c/u</small>
                            <?php if ((float)$linea["descuento"] > 0): ?>
                            <br><small>Desc: -<?= number_format((float)$linea["descuento"], 2) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="der"><?= number_format((float)$linea["total"], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <hr>

            <table>
                <tr><td>Subtotal</td><td class="der"><?= number_format((float)$venta["subtotal"], 2) ?></td></tr>
                <tr><td>IGV <?= rtrim(rtrim(number_format(porcentajeIgv(), 2, ".", ""), "0"), ".") ?>%</td><td class="der"><?= number_format((float)$venta["igv"], 2) ?></td></tr>
                <tr><td><strong>TOTAL</strong></td><td class="der"><strong>S/ <?= number_format((float)$venta["total"], 2) ?></strong></td></tr>
            </table>

            <hr>

            <table>
                <?php foreach ($venta["pagos"] as $pago): ?>
                <tr>
                    <td><?= h($pago["metodo"]) ?></td>
                    <td class="der"><?= number_format((float)$pago["monto"], 2) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr><td>Pagado</td><td class="der"><?= number_format((float)$venta["total_pagado"], 2) ?></td></tr>
                <?php if ((float)$venta["vuelto"] > 0): ?>
                <tr><td><strong>Vuelto</strong></td><td class="der"><strong><?= number_format((float)$venta["vuelto"], 2) ?></strong></td></tr>
                <?php endif; ?>
            </table>

            <?php if ($venta["estado"] === "ANULADA"): ?>
            <hr>
            <div class="centro"><strong>*** VENTA ANULADA ***</strong></div>
            <?php endif; ?>

            <hr>
            <div class="centro">Gracias por su compra</div>
            <div class="centro">Documento interno - no es comprobante tributario</div>
            <?php if ((int)$ticket["impresiones"] > 0): ?>
            <div class="centro"><small>Impresiones: <?= (int)$ticket["impresiones"] ?></small></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </section>
</div>

<script>
/* Cada impresion del ticket queda registrada (historial de impresiones). */
(function () {
  var btnWhatsApp = document.getElementById('btnEnviarWhatsApp');
  if (btnWhatsApp) {
    btnWhatsApp.addEventListener('click', function () {
      Swal.fire({
        title: 'Enviar por WhatsApp',
        text: 'Ingresa el número del cliente.',
        customClass: { popup: 'swal-whatsapp-20px' },
        input: 'tel',
        inputValue: '+51 ',
        inputAttributes: { autocomplete: 'tel', inputmode: 'tel' },
        showCancelButton: true,
        confirmButtonText: 'Continuar a WhatsApp',
        cancelButtonText: 'Cancelar',
        inputValidator: function (valor) {
          var telefono = String(valor || '').replace(/\D/g, '');
          if (telefono.indexOf('51') !== 0) telefono = '51' + telefono;
          if (!/^\d{8,15}$/.test(telefono)) {
            return 'Ingresa un número válido de Perú, incluyendo el código +51.';
          }
        }
      }).then(function (resultado) {
        if (!resultado.isConfirmed) return;

        var telefono = String(resultado.value || '').replace(/\D/g, '');
        if (telefono.indexOf('51') !== 0) telefono = '51' + telefono;

        var enlace = btnWhatsApp.getAttribute('data-url') || '';
        if (!enlace && btnWhatsApp.getAttribute('data-tipo') === 'nota de venta') {
          var urlTicket = new URL('index.php', window.location.href);
          urlTicket.searchParams.set('ruta', 'ticket_compartir');
          urlTicket.searchParams.set('id', <?= (int)$idVenta ?>);
          urlTicket.searchParams.set('token', btnWhatsApp.getAttribute('data-ticket-token') || '');
          enlace = urlTicket.href;
        }
        if (!enlace) {
          Swal.fire('Enlace no disponible', 'El comprobante todavía no tiene un enlace disponible de NubeFact.', 'warning');
          return;
        }

        var mensaje = 'Hola, te compartimos tu ' + btnWhatsApp.getAttribute('data-tipo') + ': ' + enlace;
        window.open('https://wa.me/' + telefono + '?text=' + encodeURIComponent(mensaje), '_blank', 'noopener,noreferrer');
      });
    });
  }

  var btn = document.getElementById('btnImprimirTicket');
  if (!btn) return;

  btn.addEventListener('click', function () {
    btn.disabled = true;
    var btnOriginal = btn.innerHTML;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Imprimiendo...';

    var datos = new FormData();
    datos.append('accion', 'imprimirTicket');
    datos.append('id', <?= (int)$idVenta ?>);
    datos.append('_token', <?= json_encode($csrf) ?>);

    fetch('ajax/pos.ajax.php', { method: 'POST', body: datos, credentials: 'same-origin' })
      .catch(function () { /* si falla la red, se imprime igual */ })
      .then(function () {
        btn.disabled = false;
        btn.innerHTML = btnOriginal;
        window.print();
      });
  });
})();
</script>
