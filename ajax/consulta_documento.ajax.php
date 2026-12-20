<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../modelo/consulta_documento.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

verificarCSRF();
requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Caja", "Almacen"]);

$accion = $_POST["accion"] ?? "";

if ($accion === "consultar") {
    $resultado = ConsultaDocumento::consultar($_POST["tipo"] ?? "", $_POST["numero"] ?? "");
    $resultado["ok"]
        ? jsonOk(["datos" => $resultado["datos"]], $resultado["msg"])
        : jsonError($resultado["msg"], 422);
}

jsonError("Accion no valida.", 400);
