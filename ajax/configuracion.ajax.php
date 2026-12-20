<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/configuracion.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["obtener", "series"], true);
if (!$soloLectura) {
    verificarCSRF();
}

$perfilLectura = ["SuperAdministrador", "Administrador"];

switch ($accion) {

    case "obtener":
        requerirPerfil($perfilLectura);
        jsonOk(ControladorConfiguracion::ctrObtener());

    case "series":
        requerirPerfil($perfilLectura);
        jsonOk(["series" => ControladorConfiguracion::ctrSeries()]);

    case "guardar":
        requerirPerfil(["SuperAdministrador"]);
        $respuesta = ControladorConfiguracion::ctrGuardar(
            $_POST["grupo"] ?? "",
            $_POST["datos"] ?? []
        );
        $respuesta["ok"]
            ? jsonOk(["grupos" => $respuesta["grupos"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "guardarSeries":
        requerirPerfil(["SuperAdministrador"]);
        $respuesta = ControladorConfiguracion::ctrGuardarSeries($_POST["series"] ?? []);
        $respuesta["ok"]
            ? jsonOk(["series" => $respuesta["series"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);
        break;

    case "subirImagenMarca":
        requerirPerfil(["SuperAdministrador"]);
        $respuesta = ControladorConfiguracion::ctrSubirImagenMarca(
            $_POST["tipo"] ?? "",
            $_FILES["archivo"] ?? []
        );
        $respuesta["ok"]
            ? jsonOk(["ruta" => $respuesta["ruta"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);
}

jsonError("Accion no valida.", 400);
