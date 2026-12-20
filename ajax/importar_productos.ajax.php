<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/importar_productos.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

if ($accion !== "plantilla") {
    verificarCSRF();
}

requerirPerfil(ControladorImportarProductos::ROLES);

switch ($accion) {

    case "analizar":
        $respuesta = ControladorImportarProductos::ctrAnalizar($_FILES["archivo"] ?? []);
        $respuesta["ok"]
            ? jsonOk([
                "total_filas" => $respuesta["total_filas"],
                "validas" => $respuesta["validas"],
                "errores" => $respuesta["errores"],
                "muestra" => $respuesta["muestra"],
            ], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    case "importar":
        $respuesta = ControladorImportarProductos::ctrImportar();
        $respuesta["ok"]
            ? jsonOk([
                "insertadas" => $respuesta["insertadas"],
                "omitidas" => $respuesta["omitidas"],
            ], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    case "plantilla":
        header("Content-Type: text/csv; charset=utf-8");
        header("Content-Disposition: attachment; filename=plantilla_productos.csv");
        echo ControladorImportarProductos::ctrPlantilla();
        exit;

    default:
        jsonError("Accion no valida.", 400);
}
