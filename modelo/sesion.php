<?php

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
    $parametros["secure"] = !empty($_SERVER["HTTPS"])
        && strtolower((string)$_SERVER["HTTPS"]) !== "off";
    $parametros["samesite"] = "Lax";
    session_set_cookie_params($parametros);

    if (!session_start()) {
        throw new RuntimeException("No se pudo iniciar una sesion segura.");
    }
}
