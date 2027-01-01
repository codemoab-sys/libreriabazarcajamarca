<?php
/*=============================================
VISTA: ARCHIVOS DEL DOCUMENTO DE VENTA

Sirve archivos de NubeFact dentro del sistema; para notas de venta genera el
PDF interno bajo demanda.
=============================================*/

require_once __DIR__ . "/../../controladores/ticket_pdf.controlador.php";

$idVenta = (int)($_GET["id"] ?? 0);
$archivoSolicitado = strtolower(trim((string)($_GET["archivo"] ?? "pdf")));

if (!in_array($archivoSolicitado, ["pdf", "xml", "cdr"], true)) {
    http_response_code(400);
    header("Content-Type: text/plain; charset=utf-8");
    echo "Tipo de archivo no valido.";
    exit;
}

$resultado = ControladorTicketPdf::ctrUrlArchivo($idVenta, $archivoSolicitado);
if (!$resultado["ok"] && $archivoSolicitado === "pdf") {
    $resultado = ControladorTicketPdf::ctrGenerar($idVenta);
}
if (!$resultado["ok"]) {
    http_response_code(404);
    header("Content-Type: text/plain; charset=utf-8");
    echo "Archivo no disponible: " . ($resultado["msg"] ?? "");
    exit;
}

if (isset($resultado["url"])) {
    $contenido = "";
    $limiteBytes = 20 * 1024 * 1024;
    $demasiadoGrande = false;
    $ch = curl_init($resultado["url"]);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_MAXFILESIZE, $limiteBytes);
    curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $fragmento) use (&$contenido, &$demasiadoGrande, $limiteBytes) {
        if (strlen($contenido) + strlen($fragmento) > $limiteBytes) {
            $demasiadoGrande = true;
            return 0;
        }
        $contenido .= $fragmento;
        return strlen($fragmento);
    });
    $descargaCorrecta = curl_exec($ch);
    $codigoHttp = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errorCurl = curl_error($ch);
    curl_close($ch);

    if ($demasiadoGrande) {
        http_response_code(502);
        header("Content-Type: text/plain; charset=utf-8");
        echo "NubeFact devolvio un archivo que supera el limite permitido.";
        exit;
    }
    if ($descargaCorrecta === false || $codigoHttp < 200 || $codigoHttp >= 300) {
        http_response_code(502);
        header("Content-Type: text/plain; charset=utf-8");
        echo "No se pudo obtener el archivo de NubeFact"
            . ($codigoHttp ? " (HTTP " . $codigoHttp . ")." : ": " . $errorCurl);
        exit;
    }
    if ($archivoSolicitado === "pdf" && substr($contenido, 0, 5) !== "%PDF-") {
        http_response_code(502);
        header("Content-Type: text/plain; charset=utf-8");
        echo "NubeFact no devolvio un PDF valido.";
        exit;
    }
    $xmlSinBom = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
    if (
        $archivoSolicitado === "xml"
        && !preg_match('/^\s*<(\?xml\b|[A-Za-z_!])/i', $xmlSinBom)
    ) {
        http_response_code(502);
        header("Content-Type: text/plain; charset=utf-8");
        echo "NubeFact no devolvio un XML valido.";
        exit;
    }

    $nombre = preg_replace('/[^A-Za-z0-9_.-]/', '', $resultado["numero"]);
    $extensiones = ["pdf" => "pdf", "xml" => "xml", "cdr" => "zip"];
    $mime = ["pdf" => "application/pdf", "xml" => "text/plain; charset=utf-8", "cdr" => "application/zip"];
    $disposicion = $archivoSolicitado === "cdr" ? "attachment" : "inline";

    header("Content-Type: " . $mime[$archivoSolicitado]);
    header("Content-Disposition: " . $disposicion . "; filename=\"" . $nombre . "." . $extensiones[$archivoSolicitado] . "\"");
    header("Content-Length: " . strlen($contenido));
    header("Cache-Control: private, no-store, max-age=0");
    header("X-Content-Type-Options: nosniff");
    echo $contenido;
    exit;
}

if (!isset($resultado["pdf"])) {
    http_response_code(404);
    header("Content-Type: text/plain; charset=utf-8");
    echo "El PDF del ticket no esta disponible.";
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
