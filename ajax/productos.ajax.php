<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../controladores/productos.controlador.php";

if (!sesionIniciada()) {
    jsonError("Debes iniciar sesion.", 401);
}

$accion = $_POST["accion"] ?? ($_GET["accion"] ?? "");

/* Acciones de lectura no requieren token */
$soloLectura = in_array($accion, ["listar", "obtener", "siguienteCodigo", "buscarPOS", "resumen"], true);
if (!$soloLectura) {
    verificarCSRF();
}

switch ($accion) {

    case "listar":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen"]);
        $resultado = ControladorProductos::ctrListar([
            "busqueda" => $_POST["busqueda"] ?? "",
            "categoria" => (int)($_POST["categoria"] ?? 0),
            "estado" => $_POST["estado"] ?? "",
            "orden" => $_POST["orden"] ?? "nombre",
            "pagina" => (int)($_POST["pagina"] ?? 1),
            "porPagina" => (int)($_POST["porPagina"] ?? 25),
        ]);
        jsonOk(["datos" => $resultado["datos"], "total" => $resultado["total"],
                "pagina" => $resultado["pagina"], "paginas" => $resultado["paginas"]]);

    case "obtener":
        requerirPerfil(["SuperAdministrador", "Administrador", "Almacen", "Ventas", "Caja"]);
        $respuesta = ControladorProductos::ctrObtener((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk(["producto" => $respuesta["producto"]]) : jsonError($respuesta["msg"]);

    case "siguienteCodigo":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        jsonOk(ControladorProductos::ctrSiguienteCodigo());

    case "buscarPOS":
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Caja"]);
        $productos = ControladorProductos::ctrBuscarPOS($_POST["busqueda"] ?? "", (int)($_POST["limite"] ?? 30));
        jsonOk(["productos" => $productos]);

    case "resumen":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        jsonOk(["resumen" => ControladorProductos::ctrResumen()]);

    case "crear":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrCrear($_POST, $_FILES["imagen"] ?? null);
        $respuesta["ok"] ? jsonOk(["id" => $respuesta["id"]], $respuesta["msg"]) : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "editar":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrEditar($_POST, $_FILES["imagen"] ?? null, $_POST["imagenActual"] ?? "");
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"], 422, ["errores" => $respuesta["errores"] ?? []]);

    case "agregarPresentacion":
        /* Misimos perfiles que el alta rapida de producto desde el POS */
        requerirPerfil(["SuperAdministrador", "Administrador", "Ventas", "Almacen"]);
        $respuesta = ControladorProductos::ctrAgregarPresentacion((int)($_POST["id"] ?? 0), $_POST);
        $respuesta["ok"]
            ? jsonOk(["presentacion" => $respuesta["presentacion"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    case "cambiarEstado":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrCambiarEstado((int)($_POST["id"] ?? 0), (int)($_POST["estado"] ?? 0));
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"]);

    case "eliminarImagen":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrEliminarImagen((int)($_POST["id"] ?? 0));
        $respuesta["ok"] ? jsonOk([], $respuesta["msg"]) : jsonError($respuesta["msg"]);

    case "listarImagenes":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrListarImagenes((int)($_POST["id"] ?? 0));
        $respuesta["ok"]
            ? jsonOk(["imagenes" => $respuesta["imagenes"]])
            : jsonError($respuesta["msg"], 404);

    case "subirImagen":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrSubirImagen(
            (int)($_POST["id"] ?? 0),
            $_FILES["imagen"] ?? null
        );
        $respuesta["ok"]
            ? jsonOk([
                "id" => (int)$respuesta["id"],
                "imagenes" => $respuesta["imagenes"],
            ], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    case "eliminarImagenGaleria":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrEliminarImagenGaleria(
            (int)($_POST["id_imagen"] ?? 0),
            (int)($_POST["id"] ?? 0)
        );
        $respuesta["ok"]
            ? jsonOk(["imagenes" => $respuesta["imagenes"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);

    case "marcarPrincipal":
        requerirPerfil(["SuperAdministrador", "Administrador"]);
        $respuesta = ControladorProductos::ctrMarcarPrincipal(
            (int)($_POST["id_imagen"] ?? 0),
            (int)($_POST["id"] ?? 0)
        );
        $respuesta["ok"]
            ? jsonOk(["imagenes" => $respuesta["imagenes"]], $respuesta["msg"])
            : jsonError($respuesta["msg"], 422);
}

jsonError("Accion no valida.", 400);
