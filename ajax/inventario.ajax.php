<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/inventario.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["kardex", "existencias", "resumen", "tipos", "movimientosProducto"], true);
if (!$soloLectura) {
    verificarCSRF();
}

$perfilInventario = ["SuperAdministrador", "Administrador", "Almacen"];

switch ($accion) {

    case "kardex":
        requerirPerfil($perfilInventario);
        jsonOk(ControladorInventario::ctrKardex([
            "id_producto" => (int)($_POST["id_producto"] ?? 0),
            "tipo" => $_POST["tipo"] ?? "",
            "busqueda" => $_POST["busqueda"] ?? "",
            "fecha_desde" => $_POST["fecha_desde"] ?? "",
            "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]));

    case "existencias":
        requerirPerfil($perfilInventario);
        jsonOk(ControladorInventario::ctrExistencias([
            "busqueda" => $_POST["busqueda"] ?? "",
            "id_categoria" => (int)($_POST["id_categoria"] ?? 0),
            "alerta" => $_POST["alerta"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]));

    case "resumen":
        requerirPerfil($perfilInventario);
        jsonOk(["resumen" => ControladorInventario::ctrResumen()]);

    case "tipos":
        requerirPerfil($perfilInventario);
        jsonOk(ControladorInventario::ctrTipos());

    case "movimientosProducto":
        requerirPerfil($perfilInventario);
        $respuesta = ControladorInventario::ctrMovimientosProducto((int)($_POST["id"] ?? 0));
        $respuesta["ok"]
            ? jsonOk(["producto" => $respuesta["producto"], "movimientos" => $respuesta["movimientos"]])
            : jsonError($respuesta["msg"]);

    case "ajustar":
        requerirPerfil($perfilInventario);
        $respuesta = ControladorInventario::ctrAjustar($_POST, (int)$_SESSION["id"]);
        $respuesta["ok"]
            ? jsonOk([
                "stock_anterior" => $respuesta["stock_anterior"],
                "stock_posterior" => $respuesta["stock_posterior"],
            ], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);
}

jsonError("Accion no valida.", 400);
