<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/auditoria.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

if (!in_array($accion, ["listar", "metadatos"], true)) {
    jsonError("Accion no valida.", 400);
}

requerirPerfil(ControladorAuditoria::ROLES);

switch ($accion) {

    case "listar":
        jsonOk(ControladorAuditoria::ctrListar([
            "accion" => $_POST["filtro_accion"] ?? "",
            "id_usuario" => (int)($_POST["id_usuario"] ?? 0),
            "busqueda" => $_POST["busqueda"] ?? "",
            "fecha_desde" => $_POST["fecha_desde"] ?? "",
            "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]));

    case "metadatos":
        jsonOk(ControladorAuditoria::ctrMetadatos());
}
