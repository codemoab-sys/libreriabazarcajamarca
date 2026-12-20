<?php

$idVentaCompartida = (int)($_GET["id"] ?? 0);
$tokenCompartido = (string)($_GET["token"] ?? "");

if (!ModeloPOS::mdlValidarTokenCompartirTicket($idVentaCompartida, $tokenCompartido)) {
    http_response_code(404);
    header("Content-Type: text/plain; charset=utf-8");
    echo "Ticket no disponible.";
    exit;
}

$_GET["id"] = $idVentaCompartida;
include __DIR__ . "/ticket_pdf.php";
