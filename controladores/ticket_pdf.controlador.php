<?php

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/pos.controlador.php";
require_once __DIR__ . "/../controladores/configuracion.controlador.php";

/*=============================================
TICKET INTERNO EN PDF (impresora termica 80 mm)

Genera el ticket interno en PDF con TCPDF.
La numeracion es propia (serie T) y el documento NO es un
comprobante tributario: no se envia a NubeFact.
=============================================*/

class ControladorTicketPdf
{
    static public function ctrUrlArchivo($idVenta, $tipoArchivo)
    {
        $tipoArchivo = strtolower(trim((string)$tipoArchivo));
        if (!in_array($tipoArchivo, ["pdf", "xml", "cdr"], true)) {
            return ["ok" => false, "msg" => "Tipo de archivo no valido."];
        }

        $respuesta = ControladorPOS::ctrTicket((int)$idVenta);
        if (!$respuesta["ok"]) {
            return ["ok" => false, "msg" => $respuesta["msg"] ?? "El ticket solicitado no existe."];
        }

        $venta = $respuesta["venta"];
        if (!in_array(strtoupper((string)($venta["tipo_comprobante"] ?? "")), ["BOLETA", "FACTURA"], true)) {
            return ["ok" => false, "msg" => "La venta no tiene un comprobante electronico."];
        }

        $comprobante = $venta["comprobante"] ?? null;
        if (!is_array($comprobante)) {
            return ["ok" => false, "msg" => "El comprobante electronico aun no esta disponible."];
        }

        $url = trim((string)($comprobante["enlace_del_" . $tipoArchivo] ?? ""));
        if ($tipoArchivo === "pdf" && $url === "") {
            $enlace = trim((string)($comprobante["enlace"] ?? ""));
            $esquema = strtolower((string)parse_url($enlace, PHP_URL_SCHEME));
            if (filter_var($enlace, FILTER_VALIDATE_URL) && $esquema === "https") {
                $posicionParametros = strcspn($enlace, "?#");
                $ruta = substr($enlace, 0, $posicionParametros);
                if (!preg_match('/\.pdf$/i', $ruta)) {
                    $ruta .= ".pdf";
                }
                $url = $ruta . substr($enlace, $posicionParametros);
            }
        }

        $partes = parse_url($url);
        $host = strtolower((string)($partes["host"] ?? ""));
        $hostNubeFact = $host === "nubefact.com"
            || preg_match('/\.nubefact\.com$/', $host)
            || $host === "pse.pe"
            || preg_match('/\.pse\.pe$/', $host);
        $esquema = strtolower((string)($partes["scheme"] ?? ""));
        $puerto = isset($partes["port"]) ? (int)$partes["port"] : null;
        $puertoValido = ($esquema === "https" && ($puerto === null || $puerto === 443))
            || ($esquema === "http" && ($puerto === null || $puerto === 80));
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ["ok" => false, "msg" => "NubeFact devolvio una URL no valida para este archivo."];
        }
        if (!$hostNubeFact) {
            return ["ok" => false, "msg" => "El enlace no pertenece a un dominio oficial de NubeFact."];
        }
        if (isset($partes["user"]) || isset($partes["pass"])) {
            return ["ok" => false, "msg" => "El enlace de NubeFact contiene credenciales no permitidas."];
        }
        if (!$puertoValido) {
            return ["ok" => false, "msg" => "El enlace de NubeFact usa un protocolo o puerto no permitido."];
        }

        if ($esquema === "http") {
            $url = "https://" . $host . ($partes["path"] ?? "");
            if (isset($partes["query"])) {
                $url .= "?" . $partes["query"];
            }
        }

        return ["ok" => true, "url" => $url, "tipo" => $tipoArchivo, "numero" => $comprobante["serie"] . "-" . (int)$comprobante["numero"]];
    }

    /* Los comprobantes electronicos reutilizan el PDF de NubeFact; las notas
       generan el PDF interno solo cuando se solicita esta ruta. */
    static public function ctrGenerar($idVenta)
    {
        $idVenta = (int)$idVenta;
        if ($idVenta <= 0) {
            return ["ok" => false, "msg" => "Ticket no valido."];
        }

        $respuesta = ControladorPOS::ctrTicket($idVenta);
        if (!$respuesta["ok"]) {
            return ["ok" => false, "msg" => $respuesta["msg"] ?? "El ticket solicitado no existe."];
        }

        $venta = $respuesta["venta"];
        $tipoVenta = strtoupper((string)($venta["tipo_comprobante"] ?? "NOTA"));
        if (in_array($tipoVenta, ["BOLETA", "FACTURA"], true)) {
            return self::ctrUrlArchivo($idVenta, "pdf");
        }

        $empresa = $respuesta["empresa"];
        $ticket = $venta["ticket"];
        $numero = str_pad((int)$ticket["numero"], 6, "0", STR_PAD_LEFT);

        require_once __DIR__ . "/../extensiones/tcpdf.php";

        /* Formato: 80 mm de ancho (impresora termica), alto variable. */
        $pdf = new TCPDF("P", "mm", array(80, 200), "UTF-8", false);

        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);
        $pdf->SetMargins(3, 3, 3);
        $pdf->SetAutoPageBreak(true, 6);
        $pdf->AddPage();

        /* Logo de la empresa (el mismo del menu) si esta configurado */
        $rutaLogo = ControladorConfiguracion::ctrRutaImagenMarca("logo");
        if ($rutaLogo !== "") {
            $archivoLogo = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $rutaLogo);
            $tamanoLogo = @getimagesize($archivoLogo);
            if ($tamanoLogo && $tamanoLogo[0] > 0) {
                $anchoLogo = 40; /* mm */
                $altoLogo = round($anchoLogo * $tamanoLogo[1] / $tamanoLogo[0], 1);
                $pdf->Image($archivoLogo, (80 - $anchoLogo) / 2, $pdf->GetY(), $anchoLogo, $altoLogo);
                $pdf->SetY($pdf->GetY() + $altoLogo + 2);
            }
        }

        $pdf->SetFont("helvetica", "B", 10);
        $pdf->Cell(0, 5, mb_strtoupper($empresa["razon_social"], "UTF-8"), 0, 1, "C");

        $pdf->SetFont("helvetica", "", 8);
        if ($empresa["ruc"] !== "") {
            $pdf->Cell(0, 4, "RUC: " . $empresa["ruc"], 0, 1, "C");
        }
        if ($empresa["domicilio"] !== "") {
            $pdf->Cell(0, 4, $empresa["domicilio"], 0, 1, "C");
        }
        if ($empresa["telefono"] !== "") {
            $pdf->Cell(0, 4, "Tel: " . $empresa["telefono"], 0, 1, "C");
        }

        $pdf->SetFont("helvetica", "B", 9);
        $pdf->Cell(0, 5, "TICKET INTERNO", 0, 1, "C");
        $pdf->SetFont("helvetica", "", 8);
        $pdf->Cell(0, 4, $ticket["serie"] . "-" . $numero, 0, 1, "C");
        $pdf->Cell(0, 4, "Fecha: " . date("d/m/Y H:i", strtotime($venta["fecha"])), 0, 1, "C");
        $pdf->Cell(0, 4, "Cajero: " . $venta["usuario"], 0, 1, "C");
        $pdf->Cell(0, 4, "Venta: " . $venta["codigo"], 0, 1, "C");
        $pdf->Cell(0, 4, "Cliente: " . $venta["cliente"], 0, 1, "C");

        if ($venta["cliente_documento"] && $venta["cliente_documento"] !== "00000000") {
            $pdf->Cell(0, 4, "Doc: " . $venta["cliente_documento"], 0, 1, "C");
        }

        self::linea($pdf);

        /* Detalle */
        $html = '<table style="width:100%; border-collapse:collapse;" cellpadding="1" cellspacing="0">
                    <tr>
                        <td style="width:14%; font-size:8px;"><b>Cant.</b></td>
                        <td style="width:52%; font-size:8px;"><b>Producto</b></td>
                        <td style="width:34%; font-size:8px; text-align:right;"><b>Importe</b></td>
                    </tr>';

        foreach ($venta["detalle"] as $linea) {
            $cantidad = rtrim(rtrim(number_format((float)$linea["cantidad"], 3, ".", ""), "0"), ".");
            /* Se escapan los datos y luego se anaden las etiquetas HTML. */
            $nombre = (string)$linea["producto_nombre"];
            if (!empty($linea["presentacion_nombre"])) {
                $nombre .= " (" . $linea["presentacion_nombre"] . ")";
            }
            $detalle = htmlspecialchars($nombre, ENT_QUOTES, "UTF-8")
                . " (" . number_format((float)$linea["precio_unitario"], 2, ".", "") . ")";
            if ((float)$linea["descuento"] > 0) {
                $detalle .= "<br/>Desc: -" . number_format((float)$linea["descuento"], 2, ".", "");
            }
            $html .= '<tr>
                        <td style="font-size:8px;">' . htmlspecialchars($cantidad, ENT_QUOTES, "UTF-8") . '</td>
                        <td style="font-size:8px;">' . $detalle . '</td>
                        <td style="font-size:8px; text-align:right;">'
                            . number_format((float)$linea["total"], 2, ".", "") . '</td>
                      </tr>';
        }

        $html .= '</table>';
        $pdf->writeHTML($html, true, false, false, false, "");

        self::linea($pdf);

        /* Totales */
        $pdf->SetFont("helvetica", "", 8);
        $pdf->Cell(40, 4, "Subtotal", 0, 0);
        $pdf->Cell(34, 4, number_format((float)$venta["subtotal"], 2, ".", ""), 0, 1, "R");
        $pdf->Cell(40, 4, "IGV " . self::igvTexto() . "%", 0, 0);
        $pdf->Cell(34, 4, number_format((float)$venta["igv"], 2, ".", ""), 0, 1, "R");

        $pdf->SetFont("helvetica", "B", 9);
        $pdf->Cell(40, 5, "TOTAL", 0, 0);
        $pdf->Cell(34, 5, "S/ " . number_format((float)$venta["total"], 2, ".", ""), 0, 1, "R");
        $pdf->SetFont("helvetica", "", 8);

        self::linea($pdf);

        /* Pagos */
        foreach ($venta["pagos"] as $pago) {
            $pdf->Cell(40, 4, (string)$pago["metodo"], 0, 0);
            $pdf->Cell(34, 4, number_format((float)$pago["monto"], 2, ".", ""), 0, 1, "R");
        }

        $pdf->Cell(40, 4, "Pagado", 0, 0);
        $pdf->Cell(34, 4, number_format((float)$venta["total_pagado"], 2, ".", ""), 0, 1, "R");

        if ((float)$venta["vuelto"] > 0) {
            $pdf->SetFont("helvetica", "B", 9);
            $pdf->Cell(40, 5, "Vuelto", 0, 0);
            $pdf->Cell(34, 5, number_format((float)$venta["vuelto"], 2, ".", ""), 0, 1, "R");
            $pdf->SetFont("helvetica", "", 8);
        }

        if ($venta["estado"] === "ANULADA") {
            $pdf->Cell(0, 5, "*** VENTA ANULADA ***", 0, 1, "C");
        }

        self::linea($pdf);

        $pdf->Cell(0, 4, "Gracias por su compra", 0, 1, "C");
        $pdf->SetFont("helvetica", "I", 6);
        $pdf->Cell(0, 3, "Documento interno - no es comprobante tributario", 0, 1, "C");
        if ((int)$ticket["impresiones"] > 0) {
            $pdf->Cell(0, 3, "Impresiones: " . (int)$ticket["impresiones"], 0, 1, "C");
        }

        return [
            "ok" => true,
            "pdf" => $pdf->Output("ticket.pdf", "S"),
            "nombre" => "ticket-" . $ticket["serie"] . "-" . $numero . ".pdf",
        ];
    }

    /*---------------------------------------------
    UTILIDADES
    ---------------------------------------------*/
    static private function linea($pdf)
    {
        $pdf->SetLineStyle(array("width" => 0.2, "dash" => "2,1"));
        $pdf->Line(3, $pdf->GetY(), 77, $pdf->GetY());
        $pdf->Cell(0, 4, "", 0, 1);
    }

    static private function igvTexto()
    {
        return rtrim(rtrim(number_format(porcentajeIgv(), 2, ".", ""), "0"), ".");
    }
}
