<?php
/*=============================================
VISTA: TICKET INTERNO EN PDF

Descarga la representacion del ticket interno en formato PDF
(ancho de 80 mm, para impresora termica).
=============================================*/

require_once __DIR__ . "/../../controladores/ticket_pdf.controlador.php";

$idVenta = (int)($_GET["id"] ?? 0);
$resultado = ControladorTicketPdf::ctrGenerar($idVenta);

if (!$resultado["ok"]) {
    http_response_code(404);
    header("Content-Type: text/plain; charset=utf-8");
    echo "Ticket no disponible: " . ($resultado["msg"] ?? "");
    exit;
}

$nombre = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)$resultado["nombre"]);

header("Content-Type: application/pdf");
header("Content-Disposition: inline; filename=\"" . $nombre . "\"");
header("Content-Length: " . strlen($resultado["pdf"]));
header("Cache-Control: private, max-age=0, must-revalidate");
header("Pragma: public");

echo $resultado["pdf"];
exit;
