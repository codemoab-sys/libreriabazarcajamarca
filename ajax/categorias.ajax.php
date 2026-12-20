<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/categorias.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["listar", "obtener"], true);
if (!$soloLectura) {
    verificarCSRF();
}

switch ($accion) {

    case "listar":
        $soloActivas = isset($_POST["soloActivas"]) && $_POST["soloActivas"] == 1;
        $categorias = ControladorCategorias::ctrListar($soloActivas, $_POST["busqueda"] ?? "");
        jsonOk(["categorias" => $categorias]);

    case "obtener":
        $respuesta = ControladorCategorias::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["categoria" => $respuesta["categoria"]]) : jsonError($respuesta["msg"]);

    case "crear":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorCategorias::ctrCrear($_POST);
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"]) : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorCategorias::ctrEditar($_POST);
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "eliminar":
        requerirPerfil(["SuperAdministrador"]);
        $respuesta = ControladorCategorias::ctrEliminar((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"]);
}

jsonError("Accion no valida.", 400);
