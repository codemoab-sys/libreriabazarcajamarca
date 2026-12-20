<?php

/*=============================================
ARCHIVO DE EJEMPLO DE CONFIGURACION
----------------------------------------------
1. Copiar este archivo como:  modelo/config.php
2. Completar los datos del servidor.
3. modelo/config.php esta en .gitignore y NO se sube al repositorio.
4. NUNCA dejar credenciales ni tokens reales en este archivo de ejemplo.
=============================================*/

/*---------------------------------------------
BASE DE DATOS
Local (Laragon/XAMPP): 127.0.0.1, usuario root, pass vacio
Hosting compartido: los datos que brinda el proveedor
VPS: 127.0.0.1 con el usuario de la base creada
---------------------------------------------*/
define("DB_HOST", "127.0.0.1");
define("DB_PORT", "3306"); // Puerto MySQL. Tunel SSH: 3307 (o el que se use)
define("DB_NAME", "bdmsramelina");
define("DB_USER", "root");
define("DB_PASS", "");

/*---------------------------------------------
CLAVE DE CIFRADO (32 caracteres al azar)
Se usa para cifrar secretos guardados en la tabla `configuracion`
(por ejemplo el token de NubeFact). Generar una nueva con:
  php -r "echo bin2hex(random_bytes(16));"
---------------------------------------------*/
define("APP_ENC_KEY", "CAMBIAR-POR-32-CARACTERES-ALEATORIOS");

/* IPs de proxies TLS de confianza, separadas por coma; vacío si no hay proxy. */
define("APP_TRUSTED_PROXIES", "");

/*---------------------------------------------
ZONA HORARIA
---------------------------------------------*/
define("APP_TIMEZONE", "America/Lima");

/*---------------------------------------------
HASH LEGADO (no modificar salvo migracion)
---------------------------------------------*/
define("OLD_CRYPT_SALT", '$2a$07$asxx54ahjppf45sd87a5a4dDDGsystemdev$');

function hashPassword($password)
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function checkPassword($password, $hash)
{
    if (password_verify($password, $hash)) {
        return true;
    }
    if ($hash !== "" && $hash === crypt($password, OLD_CRYPT_SALT)) {
        return true;
    }
    return false;
}

function needsRehash($hash)
{
    return password_needs_rehash($hash, PASSWORD_DEFAULT);
}
