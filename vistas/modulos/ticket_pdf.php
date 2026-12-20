<?php
/*=============================================
VISTA: PDF DEL DOCUMENTO DE VENTA

Redirige comprobantes electronicos al PDF de NubeFact; para notas de venta
genera el PDF interno bajo demanda.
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

if (!empty($resultado["url"])) {
    header("Location: " . $resultado["url"], true, 302);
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
