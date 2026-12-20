<?php

require_once __DIR__ . "/config.php";

function iniciarSesionSegura()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (ini_set("session.use_strict_mode", "1") === false) {
        throw new RuntimeException("No se pudo activar el modo estricto de sesion.");
    }

    $parametros = session_get_cookie_params();
    $parametros["httponly"] = true;
    $httpsDirecto = !empty($_SERVER["HTTPS"])
        && strtolower((string)$_SERVER["HTTPS"]) !== "off";
    $proxyIps = defined("APP_TRUSTED_PROXIES")
        ? array_filter(array_map("trim", explode(",", (string)APP_TRUSTED_PROXIES)))
        : [];
    $ipRemota = (string)($_SERVER["REMOTE_ADDR"] ?? "");
    $protocoloReenviado = strtolower(trim((string)($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "")));
    $httpsDesdeProxy = !$httpsDirecto
        && in_array($ipRemota, $proxyIps, true)
        && filter_var($ipRemota, FILTER_VALIDATE_IP)
        && $protocoloReenviado === "https";

    $parametros["secure"] = $httpsDirecto || $httpsDesdeProxy;
    $parametros["samesite"] = "Lax";
    session_set_cookie_params($parametros);

    if (!session_start()) {
        throw new RuntimeException("No se pudo iniciar una sesion segura.");
    }
}
