<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/pos.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["metadatos", "buscarProducto", "listar", "obtener", "ticket"], true);
if (!$soloLectura) {
    verificarCSRF();
}

$perfilPOS = ["SuperAdministrador", "Administrador", "Ventas", "Caja"];

switch ($accion) {

    case "metadatos":
        requerirPerfil($perfilPOS);
        jsonOk(ControladorPOS::ctrMetadatos());

    case "buscarProducto":
        requerirPerfil($perfilPOS);
        jsonOk(["productos" => ControladorPOS::ctrBuscarProductos(
            $_POST["busqueda"] ?? "",
            (int)($_POST["limite"] ?? 20)
        )]);

    case "listar":
        requerirPerfil($perfilPOS);
        jsonOk(ControladorPOS::ctrListarVentas([
            "busqueda" => $_POST["busqueda"] ?? "",
            "estado" => $_POST["estado"] ?? "",
            "tipo_comprobante" => $_POST["tipo_comprobante"] ?? "",
            "fecha_desde" => $_POST["fecha_desde"] ?? "",
            "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 15),
        ]));

    case "obtener":
        requerirPerfil($perfilPOS);
        $respuesta = ControladorPOS::ctrObtenerVenta((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["venta" => $respuesta["venta"]]) : jsonError($respuesta["msg"]);

    case "ticket":
        requerirPerfil($perfilPOS);
        $respuesta = ControladorPOS::ctrTicket((int)($_POST["id"] ?? 0));
        $respuesta["ok"]
            ? jsonOk(["venta" => $respuesta["venta"], "empresa" => $respuesta["empresa"]])
            : jsonError($respuesta["msg"]);

    case "registrar":
        requerirPerfil($perfilPOS);
        $respuesta = ControladorPOS::ctrRegistrar($_POST, (int)$_SESSION["id"]);
        $respuesta["ok"]
            ? jsonOk([
                "id" => $respuesta["id"],
                "codigo" => $respuesta["codigo"],
                "totales" => $respuesta["totales"],
                "total_pagado" => $respuesta["total_pagado"],
                "vuelto" => $respuesta["vuelto"],
            ], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "crearProducto":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Almacen"]);
        $respuesta = ControladorPOS::ctrCrearProducto($_POST);
        $respuesta["ok"]
            ? jsonOk(["id" => (int)$respuesta["id"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "anular":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas"]);
        $respuesta = ControladorPOS::ctrAnular(
            (int)($_POST["id"] ?? 0),
            $_POST["motivo"] ?? "",
            (int)$_SESSION["id"]
        );
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
                         : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "imprimirTicket":
        requerirPerfil($perfilPOS);
        $respuesta = ControladorPOS::ctrImprimirTicket((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
                         : jsonError($respuesta["msg"], 422);
}

jsonError("Accion no valida.", 400);
