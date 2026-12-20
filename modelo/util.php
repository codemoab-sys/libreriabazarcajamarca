<?php

/*=============================================
HELPERS GENERALES DEL SISTEMA
=============================================*/

function h($text)
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

/*=============================================
VERSIONADO AUTOMATICO DE RECURSOS
Agrega ?v=<fecha de modificacion> a los JS/CSS locales para que
el navegador los descargue de nuevo cada vez que se modifican.
Asi el usuario final NO necesita Ctrl + F5.
=============================================*/
function versionarRecurso($ruta)
{
    $ruta = trim((string)$ruta);
    if ($ruta === "") {
        return "";
    }
    $absoluta = __DIR__ . "/../" . ltrim($ruta, "/");
    $version = is_file($absoluta) ? (string)filemtime($absoluta) : (string)time();
    $separador = strpos($ruta, "?") === false ? "?" : "&";
    return $ruta . $separador . "v=" . $version;
}

function alerta($title, $icon = 'success', $redirect = null)
{
    $title = addslashes($title);
    $js = "Swal.fire({title: '{$title}', icon: '{$icon}'";
    if ($redirect) {
        $redirect = addslashes($redirect);
        $js .= "}).then((result) => { window.location = '{$redirect}'; })";
    } else {
        $js .= "})";
    }
    return "<script>{$js}</script>";
}

function es_role($rol)
{
    return isset($_SESSION['perfil']) && $_SESSION['perfil'] === $rol;
}

function es_superadmin()
{
    return es_role('SuperAdministrador');
}

function es_admin()
{
    return es_role('Administrador');
}

function tiene_acceso(...$roles)
{
    /* Acepta tanto tiene_acceso("a","b") como tiene_acceso(["a","b"])
       e incluso el doble anidamiento que produce requerirPerfil() */
    while (count($roles) === 1 && is_array($roles[0])) {
        $roles = $roles[0];
    }
    if (count($roles) === 0) {
        return false;
    }
    return isset($_SESSION['perfil']) && in_array($_SESSION['perfil'], $roles, true);
}

/*=============================================
SESION Y CONTROL DE ACCESO
=============================================*/

function sesionIniciada()
{
    return isset($_SESSION["iniciarSesion"]) && $_SESSION["iniciarSesion"] === "ok";
}

function requerirLogin()
{
    if (!sesionIniciada()) {
        header("Location: login");
        exit;
    }
}

function requerirPerfil(...$roles)
{
    requerirLogin();
    if (!tiene_acceso(...$roles)) {
        http_response_code(403);
        if (esAjax()) {
            echo json_encode(["ok" => false, "msg" => "No tienes permisos para realizar esta accion."]);
        } else {
            header("Location: principal");
        }
        exit;
    }
}

function esAjax()
{
    return (isset($_SERVER["HTTP_X_REQUESTED_WITH"]) && strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) === "xmlhttprequest")
        || (isset($_SERVER["CONTENT_TYPE"]) && stripos($_SERVER["CONTENT_TYPE"], "application/json") !== false);
}

/*=============================================
RESPUESTAS JSON ESTANDAR PARA AJAX
=============================================*/

function jsonOk($datos = [], $mensaje = null)
{
    header("Content-Type: application/json; charset=utf-8");
    $respuesta = ["ok" => true];
    if ($mensaje !== null) {
        $respuesta["msg"] = $mensaje;
    }
    echo json_encode(array_merge($respuesta, $datos), JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonError($mensaje, $codigo = 400, $extra = [])
{
    header("Content-Type: application/json; charset=utf-8");
    http_response_code($codigo);
    echo json_encode(array_merge(["ok" => false, "msg" => $mensaje], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

/*=============================================
PROTECCION CSRF
=============================================*/

function tokenCSRF()
{
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_token"];
}

function campoCSRF()
{
    return '<input type="hidden" name="_token" value="' . h(tokenCSRF()) . '">';
}

function rotarTokenCSRF()
{
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function verificarCSRF($token = null)
{
    $token = $token ?? ($_POST["_token"] ?? $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "");
    if (empty($_SESSION["csrf_token"]) || empty($token) || !hash_equals($_SESSION["csrf_token"], $token)) {
        jsonError("Sesion invalida o token de seguridad expirado. Recarga la pagina.", 419);
    }
}

/*=============================================
AUDITORIA
=============================================*/

function auditar($accion, $tabla = null, $registroId = null, $detalle = null)
{
    if (!class_exists('ModeloAuditoria')) {
        require_once __DIR__ . '/auditoria.modelo.php';
    }
    ModeloAuditoria::mdlRegistrar($accion, $tabla, $registroId, $detalle);
}

/*=============================================
VALIDACIONES COMUNES
=============================================*/

function soloNumero($valor, $defecto = 0)
{
    return is_numeric($valor) ? (float)$valor : (float)$defecto;
}

function limpiarTexto($valor, $max = null)
{
    $valor = trim((string)$valor);
    $valor = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $valor);
    if ($max !== null) {
        $valor = mb_substr($valor, 0, $max, 'UTF-8');
    }
    return $valor;
}

function money($monto)
{
    return number_format((float)$monto, 2, '.', '');
}

/*=============================================
IGV (porcentaje configurable desde Configuracion)

El porcentaje se lee de la tabla `configuracion`
(clave `porcentaje_igv`, 18.00 por defecto).
Todas las operaciones que desglosen IGV deben usar
esta funcion para que venta, ticket y comprobante
electronico cuadren entre si.
=============================================*/

function porcentajeIgv()
{
    if (!class_exists('ModeloConfiguracion')) {
        require_once __DIR__ . '/configuracion.modelo.php';
    }
    $valor = (float)ModeloConfiguracion::mdlObtener("porcentaje_igv", "18.00");
    if ($valor <= 0 || $valor > 100) {
        $valor = 18.00;
    }
    return $valor;
}

/* Factor multiplicador del precio con IGV: 1.18 con IGV de 18 %. */
function factorIgv()
{
    return 1 + (porcentajeIgv() / 100);
}

/* Desglose de una linea de venta segun el manual de NubeFact.

   - valor_unitario : precio unitario SIN IGV
   - descuento_base : descuento de la linea SIN IGV (NubeFact aplica
                       el descuento antes de los impuestos)
   - subtotal       : valor_unitario * cantidad - descuento_base
   - total          : importe bruto de la linea con IGV
   - igv            : la diferencia, que absorbe el redondeo

   El total nunca se altera por el redondeo: el cliente paga
   exactamente el importe de la linea con IGV. */
function desglosarLinea($cantidad, $precio, $descuento = 0)
{
    $factor = factorIgv();
    $cantidad = (float)$cantidad;
    $precio = round((float)$precio, 2);
    $descuento = round((float)$descuento, 2);

    $bruto = round($cantidad * $precio, 2);
    if ($descuento > $bruto) {
        $descuento = $bruto;
    }

    $valorUnitario = round($precio / $factor, 4);
    $descuentoBase = round($descuento / $factor, 2);
    $total = round($bruto - $descuento, 2);
    $subtotal = round($valorUnitario * $cantidad - $descuentoBase, 2);
    $igv = round($total - $subtotal, 2);

    return [
        "cantidad" => $cantidad,
        "precio_unitario" => $precio,
        "valor_unitario" => $valorUnitario,
        "descuento" => $descuento,
        "descuento_base" => $descuentoBase,
        "subtotal" => $subtotal,
        "igv" => $igv,
        "total" => $total,
    ];
}

/* Devuelve la fecha si es YYYY-MM-DD valida, o el valor por defecto */
function soloFecha($valor, $defecto = '')
{
    $valor = trim((string)$valor);
    if ($valor === '') {
        return $defecto;
    }
    $fecha = DateTime::createFromFormat('Y-m-d', $valor);
    if (!$fecha || $fecha->format('Y-m-d') !== $valor) {
        return $defecto;
    }
    return $valor;
}
