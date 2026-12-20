<?php

require_once "config.php";

class Conexion
{

    static private $link = null;

    static public function conectar()
    {

        if (self::$link === null) {
            $opciones = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => true,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ];

            $dsn = "mysql:host=" . DB_HOST;
            if (defined("DB_PORT") && DB_PORT !== "") {
                $dsn .= ";port=" . DB_PORT;
            }
            $dsn .= ";dbname=" . DB_NAME . ";charset=utf8mb4";

            self::$link = new PDO(
                $dsn,
                DB_USER,
                DB_PASS,
                $opciones
            );
            self::$link->exec("SET NAMES utf8mb4");
            self::$link->exec("SET time_zone = '-05:00'");
        }

        return self::$link;
    }

}
