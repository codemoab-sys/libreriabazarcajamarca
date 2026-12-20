<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/comprobantes.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

$accionesEscritura = ["emitir", "anular"];
if (in_array($accion, $accionesEscritura, true)) {
    verificarCSRF();
}

switch ($accion) {

    case "listar":
        requerirPerfil(ControladorComprobantes::ROLES_EMISION);
        $filtros = [
            "estado" => $_POST["estado"] ?? "",
            "fecha_desde" => $_POST["fecha_desde"] ?? "",
            "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
        ];
        jsonOk(["comprobantes" => ControladorComprobantes::ctrListar($filtros)]);

    case "pendientes":
        requerirPerfil(ControladorComprobantes::ROLES_EMISION);
        $filtros = [
            "fecha_desde" => $_POST["fecha_desde"] ?? "",
            "fecha_hasta" => $_POST["fecha_hasta"] ?? "",
        ];
        jsonOk(["ventas" => ControladorComprobantes::ctrVentasSinComprobante($filtros)]);

    case "obtener":
        requerirPerfil(ControladorComprobantes::ROLES_EMISION);
        $id = (int)($_POST["id"] ?? 0);
        $datos = ControladorComprobantes::ctrObtener($id);
        if (!$datos) {
            jsonError("Comprobante no encontrado.", 404);
        }
        jsonOk(["comprobante" => $datos]);

    case "emitir":
        requerirPerfil(ControladorComprobantes::ROLES_EMISION);
        $idVenta = (int)($_POST["id_venta"] ?? 0);
        $tipo = strtoupper(trim($_POST["tipo"] ?? ""));
        $tipo = in_array($tipo, ["FACTURA", "BOLETA"], true) ? $tipo : null;
        $resp = ControladorComprobantes::ctrEmitir($idVenta, $tipo);
        if ($resp["codigo"] !== 200) {
            jsonError($resp["msg"], $resp["codigo"], [
                "id" => $resp["id"] ?? null,
                "estado" => $resp["estado"] ?? null,
                "enlace" => $resp["enlace"] ?? null,
                "pdf" => $resp["pdf"] ?? null,
                "xml" => $resp["xml"] ?? null,
                "cdr" => $resp["cdr"] ?? null,
            ]);
        }
        jsonOk($resp);

    case "consultar":
        requerirPerfil(ControladorComprobantes::ROLES_EMISION);
        $id = (int)($_POST["id"] ?? 0);
        $resp = ControladorComprobantes::ctrConsultarEstado($id);
        if ($resp["codigo"] !== 200) {
            jsonError($resp["msg"], $resp["codigo"], ["id" => $resp["id"] ?? null, "estado" => $resp["estado"] ?? null]);
        }
        jsonOk($resp);

    case "consultarBaja":
        requerirPerfil(ControladorComprobantes::ROLES_EMISION);
        $id = (int)($_POST["id"] ?? 0);
        $resp = ControladorComprobantes::ctrConsultarAnulacion($id);
        if ($resp["codigo"] !== 200) {
            jsonError($resp["msg"], $resp["codigo"], ["id" => $resp["id"] ?? null, "estado" => $resp["estado"] ?? null]);
        }
        jsonOk($resp);

    case "anular":
        requerirPerfil(ControladorComprobantes::ROLES_ADMIN);
        $id = (int)($_POST["id"] ?? 0);
        $motivo = trim($_POST["motivo"] ?? "");
        if ($motivo === "") {
            jsonError("Indica el motivo de la anulacion.", 422);
        }
        $resp = ControladorComprobantes::ctrAnular($id, $motivo);
        if ($resp["codigo"] !== 200) {
            jsonError($resp["msg"], $resp["codigo"], ["id" => $resp["id"] ?? null, "estado" => $resp["estado"] ?? null]);
        }
        jsonOk($resp);

    default:
        jsonError("Accion no valida.", 400);
}
