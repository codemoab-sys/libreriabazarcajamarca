<?php

require_once __DIR__ . "/../modelo/usuarios.modelo.php";
require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";

/*=============================================
CONTROLADOR DE USUARIOS Y ACCESO
=============================================*/

class ControladorUsuarios
{
    const FOTO_DEFAULT = "vistas/img/usuarios/default/anonymous.png";

    /*=============================================
    INGRESO DE USUARIO
    =============================================*/

    static public function ctrIngresoUsuarioAjax($usuario, $password)
    {
        $usuario = trim((string)$usuario);
        $password = (string)$password;
        if ($usuario === "" || $password === "" || strlen($usuario) > 50 || strlen($password) > 4096) {
            return ["ok" => false, "msg" => "Usuario o contrasena incorrectos."];
        }

        try {
            $clave = (string)APP_ENC_KEY;
            if ($clave === "") {
                throw new RuntimeException("Falta la clave de la aplicación para el limitador de inicio de sesión.");
            }
            $ip = (string)($_SERVER["REMOTE_ADDR"] ?? "unknown");
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                $ip = "unknown";
            }
            $usuarioHash = hash_hmac("sha256", mb_strtolower($usuario, "UTF-8"), $clave);
            $ipHash = hash_hmac("sha256", $ip, $clave);

            if (!ModeloUsuarios::mdlRegistrarIntentoLogin($usuarioHash, $ipHash)) {
                return ["ok" => false, "msg" => "Demasiados intentos. Espera 15 minutos e intenta de nuevo."];
            }

            $respuesta = ModeloUsuarios::mdlMostrarUsuarios("usuarios", "usuario", $usuario);
            $credencialesValidas = is_array($respuesta)
                && $respuesta["usuario"] === $usuario
                && checkPassword($password, $respuesta["password"]);

            if (!$credencialesValidas) {
                return ["ok" => false, "msg" => "Usuario o contrasena incorrectos."];
            }

            ModeloUsuarios::mdlLimpiarIntentosLogin($usuarioHash, $ipHash);
            if ($respuesta["estado"] != 1) {
                return ["ok" => false, "msg" => "El usuario aun no esta activado."];
            }

            if (needsRehash($respuesta["password"])) {
                ModeloUsuarios::mdlActualizarPassword($respuesta["id"], hashPassword($password));
            }
            if (!session_regenerate_id(true)) {
                return ["ok" => false, "msg" => "No se pudo iniciar una sesion segura. Intenta nuevamente."];
            }
            $_SESSION["iniciarSesion"] = "ok";
            $_SESSION["id"] = $respuesta["id"];
            $_SESSION["nombre"] = $respuesta["nombre"];
            $_SESSION["usuario"] = $respuesta["usuario"];
            $_SESSION["foto"] = $respuesta["foto"] ?: self::FOTO_DEFAULT;
            $_SESSION["perfil"] = $respuesta["perfil"];

            auditar("USUARIO_INGRESO", "usuarios", (int)$respuesta["id"], ["usuario" => $respuesta["usuario"]]);

            return ["ok" => true, "nombre" => $respuesta["nombre"]];
        } catch (Throwable $e) {
            error_log("Inicio de sesion: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo completar el inicio de sesion. Intenta nuevamente."];
        }
    }

    /*=============================================
    LISTADOS
    =============================================*/

    static public function ctrListar($filtros = [])
    {
        return ModeloUsuarios::mdlListar([
            "busqueda" => limpiarTexto($filtros["busqueda"] ?? "", 60),
            "perfil" => trim((string)($filtros["perfil"] ?? "")),
            "estado" => ($filtros["estado"] ?? "") === "" ? "" : (int)$filtros["estado"],
            "pagina" => max(1, (int)($filtros["pagina"] ?? 1)),
            "porPagina" => max(1, min(100, (int)($filtros["porPagina"] ?? 15))),
        ]);
    }

    static public function ctrObtener($id)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Usuario no valido."];
        }
        $usuario = ModeloUsuarios::mdlObtener($id);
        if (!$usuario) {
            return ["ok" => false, "msg" => "El usuario solicitado no existe."];
        }
        unset($usuario["password"]);
        return ["ok" => true, "usuario" => $usuario];
    }

    static public function ctrPerfiles()
    {
        return ModeloUsuarios::PERFILES;
    }

    /*=============================================
    CREAR USUARIO
    =============================================*/

    static public function ctrCrear($datos)
    {
        $validacion = self::ctrValidar($datos, 0);
        if (!$validacion["ok"]) {
            return $validacion;
        }

        $resultado = ModeloUsuarios::mdlCrear([
            "nombre" => $validacion["usuario"]["nombre"],
            "usuario" => $validacion["usuario"]["usuario"],
            "password" => hashPassword($validacion["usuario"]["password"]),
            "perfil" => $validacion["usuario"]["perfil"],
            "foto" => self::FOTO_DEFAULT,
        ]);

        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo crear el usuario.",
                    "errores" => []];
        }

        auditar("USUARIO_CREAR", "usuarios", (int)$resultado["id"], [
            "usuario" => $validacion["usuario"]["usuario"],
            "perfil" => $validacion["usuario"]["perfil"],
        ]);

        return [
            "ok" => true,
            "id" => (int)$resultado["id"],
            "msg" => "Usuario creado correctamente.",
        ];
    }

    /*=============================================
    EDITAR USUARIO
    =============================================*/

    static public function ctrEditar($id, $datos)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Usuario no valido."];
        }

        $actual = ModeloUsuarios::mdlObtener($id);
        if (!$actual) {
            return ["ok" => false, "msg" => "El usuario solicitado no existe."];
        }

        $validacion = self::ctrValidar($datos, $id);
        if (!$validacion["ok"]) {
            return $validacion;
        }

        /* No se puede dejar el sistema sin super administrador activo. */
        if ($actual["perfil"] === "SuperAdministrador"
            && $validacion["usuario"]["perfil"] !== "SuperAdministrador"
            && ModeloUsuarios::mdlSuperAdministradoresActivos($id) === 0) {
            return ["ok" => false, "msg" => "No se puede quitar el perfil de SuperAdministrador: "
                . "es el unico super administrador activo."];
        }

        /* Cambio de clave opcional. */
        if ($validacion["usuario"]["password"] !== "") {
            ModeloUsuarios::mdlActualizarPassword($id, hashPassword($validacion["usuario"]["password"]));
            auditar("USUARIO_PASSWORD", "usuarios", $id, ["usuario" => $actual["usuario"]]);
        }

        $resultado = ModeloUsuarios::mdlEditar($id, [
            "nombre" => $validacion["usuario"]["nombre"],
            "usuario" => $validacion["usuario"]["usuario"],
            "perfil" => $validacion["usuario"]["perfil"],
        ]);

        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo actualizar el usuario.",
                    "errores" => []];
        }

        auditar("USUARIO_EDITAR", "usuarios", $id, [
            "usuario" => $validacion["usuario"]["usuario"],
            "perfil" => $validacion["usuario"]["perfil"],
        ]);

        return ["ok" => true, "id" => $id, "msg" => "Usuario actualizado correctamente."];
    }

    /*=============================================
    ACTIVAR / DESACTIVAR
    =============================================*/

    static public function ctrCambiarEstado($id, $estado, $idUsuarioActual)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Usuario no valido."];
        }
        $estado = (int)$estado === 1 ? 1 : 0;

        $usuario = ModeloUsuarios::mdlObtener($id);
        if (!$usuario) {
            return ["ok" => false, "msg" => "El usuario solicitado no existe."];
        }

        if ($id === (int)$idUsuarioActual && $estado === 0) {
            return ["ok" => false, "msg" => "No puedes desactivar tu propio usuario."];
        }

        if ($estado === 0 && $usuario["perfil"] === "SuperAdministrador"
            && ModeloUsuarios::mdlSuperAdministradoresActivos($id) === 0) {
            return ["ok" => false, "msg" => "No se puede desactivar: es el unico super administrador activo."];
        }

        $resultado = ModeloUsuarios::mdlCambiarEstado($id, $estado);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => "No se pudo actualizar el estado del usuario."];
        }

        auditar("USUARIO_ESTADO", "usuarios", $id, [
            "usuario" => $usuario["usuario"],
            "estado" => $estado,
        ]);

        return [
            "ok" => true,
            "id" => $id,
            "msg" => $estado === 1 ? "Usuario activado." : "Usuario desactivado.",
        ];
    }

    /*=============================================
    CAMBIAR LA PROPIA CONTRASENA
    =============================================*/

    static public function ctrCambiarPasswordPropio($passwordActual, $nueva, $idUsuario)
    {
        $idUsuario = (int)$idUsuario;
        if ($idUsuario <= 0) {
            return ["ok" => false, "msg" => "Sesion no valida."];
        }

        $usuario = ModeloUsuarios::mdlObtener($idUsuario);
        if (!$usuario) {
            return ["ok" => false, "msg" => "El usuario no existe."];
        }

        if (!checkPassword((string)$passwordActual, $usuario["password"])) {
            return ["ok" => false, "msg" => "La contrasena actual no es correcta."];
        }

        $nueva = (string)$nueva;
        if (strlen($nueva) < 8) {
            return ["ok" => false, "msg" => "La nueva contrasena debe tener al menos 8 caracteres."];
        }
        if ($nueva === (string)$passwordActual) {
            return ["ok" => false, "msg" => "La nueva contrasena debe ser distinta de la actual."];
        }

        ModeloUsuarios::mdlActualizarPassword($idUsuario, hashPassword($nueva));
        auditar("USUARIO_CAMBIO_PASSWORD", "usuarios", $idUsuario, ["usuario" => $usuario["usuario"]]);

        return ["ok" => true, "msg" => "Contrasena actualizada correctamente."];
    }

    /*=============================================
    VALIDACION (servidor)
    =============================================*/

    static private function ctrValidar($datos, $idExcluir = 0)
    {
        $errores = [];

        $nombre = limpiarTexto($datos["nombre"] ?? "", 100);
        if (mb_strlen($nombre) < 3) {
            $errores["nombre"] = "El nombre debe tener al menos 3 caracteres.";
        } elseif (!preg_match('/^[\p{L}\p{N}\s.\-]+$/u', $nombre)) {
            $errores["nombre"] = "El nombre contiene caracteres no validos.";
        }

        $usuario = mb_strtolower(limpiarTexto($datos["usuario"] ?? "", 50));
        if (!preg_match('/^[a-z0-9._\-]{3,50}$/', $usuario)) {
            $errores["usuario"] = "El usuario debe tener entre 3 y 50 caracteres "
                . "(letras, numeros, punto, guion y guion bajo).";
        } else {
            $existente = ModeloUsuarios::mdlObtenerPorUsuario($usuario);
            if ($existente && (int)$existente["id"] !== (int)$idExcluir) {
                $errores["usuario"] = "Ese nombre de usuario ya esta registrado.";
            }
        }

        $perfil = trim((string)($datos["perfil"] ?? ""));
        if (!in_array($perfil, ModeloUsuarios::PERFILES, true)) {
            $errores["perfil"] = "Perfil no valido.";
        }

        $password = (string)($datos["password"] ?? "");
        if ($password !== "" && strlen($password) < 8) {
            $errores["password"] = "La contrasena debe tener al menos 8 caracteres.";
        }
        if ($idExcluir === 0 && $password === "") {
            $errores["password"] = "Indica la contrasena del usuario.";
        }

        if ($errores) {
            return ["ok" => false, "msg" => "Revisa los datos del usuario.", "errores" => $errores];
        }

        return [
            "ok" => true,
            "errores" => [],
            "usuario" => [
                "nombre" => $nombre,
                "usuario" => $usuario,
                "perfil" => $perfil,
                "password" => $password,
            ],
        ];
    }
}
