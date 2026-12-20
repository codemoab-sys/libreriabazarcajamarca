<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/proveedores.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["listar", "obtener", "buscar", "tipos"], true);
if (!$soloLectura) {
    verificarCSRF();
}

switch ($accion) {

    case "tipos":
        jsonOk(["tipos" => ControladorProveedores::TIPOS]);

    case "listar":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen", "Ventas"]);
        jsonOk(ControladorProveedores::ctrListar([
            "busqueda" => $_POST["busqueda"] ?? "",
            "tipoDocumento" => $_POST["tipoDocumento"] ?? "",
            "estado" => $_POST["estado"] ?? "",
            "orden" => $_POST["orden"] ?? "razon_social",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]));

    case "obtener":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen", "Ventas"]);
        $respuesta = ControladorProveedores::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["proveedor" => $respuesta["proveedor"]]) : jsonError($respuesta["msg"]);

    case "buscar":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen"]);
        jsonOk(["proveedores" => ControladorProveedores::ctrBuscar(
            $_POST["busqueda"] ?? "",
            (int)($_POST["limite"] ?? 20)
        )]);

    case "crear":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen"]);
        $respuesta = ControladorProveedores::ctrCrear($_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen"]);
        $respuesta = ControladorProveedores::ctrEditar($_POST);
        $respuesta["ok"]
            ? jsonOk([], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "cambiarEstado":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProveedores::ctrCambiarEstado((int)($_POST["id"] ?? 0), (int)($_POST["estado"] ?? 0));
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"]);
}

jsonError("Accion no valida.", 400);
