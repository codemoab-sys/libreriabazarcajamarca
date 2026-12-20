<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/clientes.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["listar", "obtener", "buscarPOS", "tipos"], true);
if (!$soloLectura) {
    verificarCSRF();
}

switch ($accion) {

    case "tipos":
        jsonOk(["tipos" => ControladorClientes::TIPOS]);

    case "listar":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Caja"]);
        $resultado = ControladorClientes::ctrListar([
            "busqueda" => $_POST["busqueda"] ?? "",
            "tipoDocumento" => $_POST["tipoDocumento"] ?? "",
            "estado" => $_POST["estado"] ?? "",
            "orden" => $_POST["orden"] ?? "nombre",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]);
        jsonOk($resultado);

    case "obtener":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Caja"]);
        $respuesta = ControladorClientes::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["cliente" => $respuesta["cliente"]]) : jsonError($respuesta["msg"]);

    case "buscarPOS":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Caja"]);
        jsonOk(["clientes" => ControladorClientes::ctrBuscarPOS(
            $_POST["busqueda"] ?? "",
            (int)($_POST["limite"] ?? 20)
        )]);

    case "crear":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas"]);
        $respuesta = ControladorClientes::ctrCrear($_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas"]);
        $respuesta = ControladorClientes::ctrEditar($_POST);
        $respuesta["ok"]
            ? jsonOk([], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "cambiarEstado":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorClientes::ctrCambiarEstado((int)($_POST["id"] ?? 0), (int)($_POST["estado"] ?? 0));
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"]);
}

jsonError("Accion no valida.", 400);
