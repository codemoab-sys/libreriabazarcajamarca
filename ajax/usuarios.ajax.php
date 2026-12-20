<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/usuarios.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["listar", "obtener", "perfiles"], true);
if (!$soloLectura) {
    verificarCSRF();
}

/* La gestion de usuarios es exclusiva del SuperAdministrador.
   El cambio de propia contrasena esta disponible para todos. */
$perfilUsuarios = ["SuperAdministrador"];

switch ($accion) {

    case "listar":
        requerirPerfil($perfilUsuarios);
        jsonOk(ControladorUsuarios::ctrListar([
            "busqueda" => $_POST["busqueda"] ?? "",
            "perfil" => $_POST["perfil"] ?? "",
            "estado" => $_POST["estado"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 15),
        ]));

    case "obtener":
        requerirPerfil($perfilUsuarios);
        $respuesta = ControladorUsuarios::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"]
            ? jsonOk(["usuario" => $respuesta["usuario"]])
            : jsonError($respuesta["msg"], 404);

    case "perfiles":
        requerirLogin();
        jsonOk(["perfiles" => ControladorUsuarios::ctrPerfiles()]);

    case "crear":
        requerirPerfil($perfilUsuarios);
        $respuesta = ControladorUsuarios::ctrCrear($_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil($perfilUsuarios);
        $respuesta = ControladorUsuarios::ctrEditar((int)($_POST["id"] ?? 0), $_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "cambiarEstado":
        requerirPerfil($perfilUsuarios);
        $respuesta = ControladorUsuarios::ctrCambiarEstado(
            (int)($_POST["id"] ?? 0),
            (int)($_POST["estado"] ?? 0),
            (int)$_SESSION["id"]
        );
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    case "cambiarPassword":
        requerirLogin();
        $respuesta = ControladorUsuarios::ctrCambiarPasswordPropio(
            $_POST["password_actual"] ?? "",
            $_POST["password_nueva"] ?? "",
            (int)$_SESSION["id"]
        );
        $respuesta["ok"]
            ? jsonOk([], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    default:
        jsonError("Accion no valida.", 400);
}
