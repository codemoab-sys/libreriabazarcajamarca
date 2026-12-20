<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/metodos_pago.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["listar", "obtener", "tipos"], true);
if (!$soloLectura) {
    verificarCSRF();
}

$perfilGestion = ControladorMetodosPago::ROLES_GESTION;

switch ($accion) {

    case "listar":
        requerirPerfil($perfilGestion);
        jsonOk(["metodos" => ControladorMetodosPago::ctrListar(false)]);

    case "obtener":
        requerirPerfil($perfilGestion);
        $respuesta = ControladorMetodosPago::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"]
            ? jsonOk(["metodo" => $respuesta["metodo"]])
            : jsonError($respuesta["msg"], 404);

    case "tipos":
        requerirPerfil($perfilGestion);
        jsonOk(["tipos" => ControladorMetodosPago::ctrTipos()]);

    case "crear":
        requerirPerfil($perfilGestion);
        $respuesta = ControladorMetodosPago::ctrCrear($_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil($perfilGestion);
        $respuesta = ControladorMetodosPago::ctrEditar((int)($_POST["id"] ?? 0), $_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "cambiarEstado":
        requerirPerfil($perfilGestion);
        $respuesta = ControladorMetodosPago::ctrCambiarEstado(
            (int)($_POST["id"] ?? 0),
            (int)($_POST["estado"] ?? 0)
        );
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    default:
        jsonError("Accion no valida.", 400);
}
