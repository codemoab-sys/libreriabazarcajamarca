<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/caja.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$soloLectura = in_array($accion, ["estado", "metodos", "listarMovimientos", "listarAperturas", "detalleApertura"], true);
if (!$soloLectura) {
    verificarCSRF();
}

$perfilCaja = ["SuperAdministrador", "Administrador", "Caja"];

switch ($accion) {

    case "estado":
        requerirPerfil($perfilCaja);
        jsonOk(ControladorCaja::ctrEstado());

    case "metodos":
        requerirPerfil($perfilCaja);
        jsonOk(["metodos" => ControladorCaja::ctrMetodosPago()]);

    case "listarMovimientos":
        requerirPerfil($perfilCaja);
        jsonOk(ControladorCaja::ctrListarMovimientos([
            "id_apertura" => (int)($_POST["id_apertura"] ?? 0),
            "tipo" => $_POST["tipo"] ?? "",
            "id_metodo_pago" => (int)($_POST["id_metodo_pago"] ?? 0),
            "busqueda" => $_POST["busqueda"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]));

    case "listarAperturas":
        requerirPerfil($perfilCaja);
        jsonOk(ControladorCaja::ctrListarAperturas([
            "estado" => $_POST["estado"] ?? "",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 15),
        ]));

    case "detalleApertura":
        requerirPerfil($perfilCaja);
        jsonOk(ControladorCaja::ctrDetalleApertura((int)($_POST["id_apertura"] ?? 0)));

    case "abrir":
        requerirPerfil($perfilCaja);
        $respuesta = ControladorCaja::ctrAbrir(
            $_POST["monto_inicial"] ?? 0,
            (int)($_POST["id_vendedor"] ?? $_SESSION["id"]),
            $_POST["numero_referencia"] ?? ""
        );
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"]) : jsonError($respuesta["msg"]);

    case "cerrar":
        requerirPerfil($perfilCaja);
        $respuesta = ControladorCaja::ctrCerrar(
            $_POST["monto_contado"] ?? "",
            $_POST["observaciones"] ?? "",
            (int)$_SESSION["id"]
        );
        $respuesta["ok"] ? jsonOk($respuesta["cierre"] ?? [], $respuesta["msg"]) : jsonError($respuesta["msg"]);

    case "registrarMovimiento":
        requerirPerfil($perfilCaja);
        $respuesta = ControladorCaja::ctrRegistrarMovimiento($_POST, (int)$_SESSION["id"]);
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"]) : jsonError($respuesta["msg"]);
}

jsonError("Accion no valida.", 400);
