<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/reportes.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

/* Solo lectura: no requiere token CSRF */
$acciones = ["metadatos", "resumen", "ejecutar"];
if (!in_array($accion, $acciones, true)) {
    jsonError("Accion no valida.", 400);
}

$perfilReportes = ["SuperAdministrador", "Administrador", "Almacen", "Caja"];

$filtros = [
    "fecha_desde" => $_POST["fecha_desde"] ?? "",
    "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
    "id_usuario" => (int)($_POST["id_usuario"] ?? 0),
    "id_proveedor" => (int)($_POST["id_proveedor"] ?? 0),
];

switch ($accion) {

    case "metadatos":
        requerirPerfil($perfilReportes);
        jsonOk(ControladorReportes::ctrMetadatos());

    case "resumen":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        jsonOk(["resumen" => ControladorReportes::ctrResumen($filtros)]);

    case "ejecutar":
        requerirPerfil($perfilReportes);
        $respuesta = ControladorReportes::ctrEjecutar($_POST["reporte"] ?? "", $filtros);
        if ($respuesta["codigo"] !== 200) {
            jsonError($respuesta["msg"], $respuesta["codigo"]);
        }
        jsonOk($respuesta["datos"]);
}
