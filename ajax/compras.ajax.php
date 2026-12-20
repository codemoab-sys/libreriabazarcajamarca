<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/compras.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["listar", "obtener", "buscarProducto", "metadatos"], true);
if (!$soloLectura) {
    verificarCSRF();
}

$perfilCompras = ["SuperAdministrador", "Administrador", "Almacen"];

switch ($accion) {

    case "listar":
        requerirPerfil($perfilCompras);
        jsonOk(ControladorCompras::ctrListar([
            "busqueda" => $_POST["busqueda"] ?? "",
            "estado" => $_POST["estado"] ?? "",
            "id_proveedor" => (int)($_POST["id_proveedor"] ?? 0),
            "fecha_desde" => $_POST["fecha_desde"] ?? "",
            "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 15),
        ]));

    case "obtener":
        requerirPerfil($perfilCompras);
        $respuesta = ControladorCompras::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["compra" => $respuesta["compra"]]) : jsonError($respuesta["msg"]);

    case "buscarProducto":
        requerirPerfil($perfilCompras);
        jsonOk(["productos" => ControladorCompras::ctrBuscarProductos(
            $_POST["busqueda"] ?? "",
            (int)($_POST["limite"] ?? 20)
        )]);

    case "metadatos":
        requerirPerfil($perfilCompras);
        jsonOk(ControladorCompras::ctrMetadatos());

    case "crear":
        requerirPerfil($perfilCompras);
        $respuesta = ControladorCompras::ctrCrear($_POST, (int)$_SESSION["id"]);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"], "totales" => $respuesta["totales"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil($perfilCompras);
        $respuesta = ControladorCompras::ctrEditar($_POST, (int)$_SESSION["id"]);
        $respuesta["ok"]
            ? jsonOk(["id" => $respuesta["id"], "totales" => $respuesta["totales"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "registrar":
        requerirPerfil($perfilCompras);
        $respuesta = ControladorCompras::ctrRegistrar((int)($_POST["id"] ?? 0), (int)$_SESSION["id"]);
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
                         : jsonError($respuesta["msg"], 422);

    case "pago":
        /* Pago parcial de compra a credito (cuentas por pagar) */
        requerirPerfil($perfilCompras);
        $respuesta = ControladorCompras::ctrPagar(
            (int)($_POST["id"] ?? 0),
            $_POST,
            (int)$_SESSION["id"]
        );
        $respuesta["ok"]
            ? jsonOk(["saldo" => $respuesta["saldo"], "pagos" => $respuesta["pagos"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "anular":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorCompras::ctrAnular(
            (int)($_POST["id"] ?? 0),
            $_POST["motivo"] ?? "",
            (int)$_SESSION["id"]
        );
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"])
                         : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "eliminar":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorCompras::ctrEliminar((int)($_POST["id"] ?? 0), (int)$_SESSION["id"]);
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"], 422);
}

jsonError("Accion no valida.", 400);
