<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

require_once "../controladores/usuarios.controlador.php";
require_once "../modelo/usuarios.modelo.php";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["usuario"]) && isset($_POST["password"])) {
    $respuesta = ControladorUsuarios::ctrIngresoUsuarioAjax($_POST["usuario"], $_POST["password"]);
    echo json_encode($respuesta);
} else {
    echo json_encode(["ok" => false, "msg" => "Solicitud inválida"]);
}
