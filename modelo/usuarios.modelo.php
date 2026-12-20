<?php

require_once "conexion.php";

/*=============================================
USUARIOS Y ACCESO

Tabla `usuarios`:
  id, nombre, usuario (unico), password (hash), perfil, foto, fecha, estado

Perfiles del sistema:
  SuperAdministrador, Administrador, Ventas, Caja, Almacen
=============================================*/

class ModeloUsuarios
{
    const PERFILES = ["SuperAdministrador", "Administrador", "Ventas", "Caja", "Almacen"];
    const LOGIN_MAX_INTENTOS = 5;
    const LOGIN_MAX_INTENTOS_IP = 50;

    /*---------------------------------------------
    LECTURA (login)
    ---------------------------------------------*/
    static public function mdlRegistrarIntentoLogin($usuarioHash, $ipHash)
    {
        $db = Conexion::conectar();
        $nombreBloqueo = "login_" . substr(hash("sha256", $ipHash), 0, 58);
        $stmt = $db->prepare("SELECT GET_LOCK(:nombre, 3)");
        $stmt->bindValue(":nombre", $nombreBloqueo, PDO::PARAM_STR);
        $stmt->execute();
        $bloqueoObtenido = (int)$stmt->fetchColumn();
        $stmt = null;
        if ($bloqueoObtenido !== 1) {
            throw new RuntimeException("No se pudo bloquear el registro de intentos de inicio de sesión.");
        }

        try {
            $db->exec(
                "DELETE FROM login_intentos
                 WHERE creado_en < DATE_SUB(NOW(), INTERVAL 1 DAY)
                 ORDER BY creado_en ASC
                 LIMIT 100"
            );
            $stmt = $db->prepare(
                "DELETE FROM login_intentos
                 WHERE usuario_hash = :usuario
                   AND ip_hash = :ip
                   AND creado_en < DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
            );
            $stmt->execute([":usuario" => $usuarioHash, ":ip" => $ipHash]);

            $stmt = $db->prepare(
                "SELECT COUNT(*) FROM login_intentos
                 WHERE usuario_hash = :usuario AND ip_hash = :ip
                   AND creado_en >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
            );
            $stmt->execute([":usuario" => $usuarioHash, ":ip" => $ipHash]);
            if ((int)$stmt->fetchColumn() >= self::LOGIN_MAX_INTENTOS) {
                return false;
            }

            $stmt = $db->prepare(
                "SELECT COUNT(*) FROM login_intentos
                 WHERE ip_hash = :ip
                   AND creado_en >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)"
            );
            $stmt->execute([":ip" => $ipHash]);
            if ((int)$stmt->fetchColumn() >= self::LOGIN_MAX_INTENTOS_IP) {
                return false;
            }

            $stmt = $db->prepare(
                "INSERT INTO login_intentos (usuario_hash, ip_hash, creado_en)
                 VALUES (:usuario, :ip, NOW())"
            );
            $stmt->execute([":usuario" => $usuarioHash, ":ip" => $ipHash]);
            return true;
        } finally {
            $stmt = $db->prepare("SELECT RELEASE_LOCK(:nombre)");
            $stmt->bindValue(":nombre", $nombreBloqueo, PDO::PARAM_STR);
            $stmt->execute();
        }
    }

    static public function mdlLimpiarIntentosLogin($usuarioHash, $ipHash)
    {
        $db = Conexion::conectar();
        $nombreBloqueo = "login_" . substr(hash("sha256", $ipHash), 0, 58);
        $stmt = $db->prepare("SELECT GET_LOCK(:nombre, 3)");
        $stmt->bindValue(":nombre", $nombreBloqueo, PDO::PARAM_STR);
        $stmt->execute();
        $bloqueoObtenido = (int)$stmt->fetchColumn();
        $stmt = null;
        if ($bloqueoObtenido !== 1) {
            throw new RuntimeException("No se pudo limpiar el registro de intentos de inicio de sesión.");
        }

        try {
            $stmt = $db->prepare(
                "DELETE FROM login_intentos WHERE usuario_hash = :usuario AND ip_hash = :ip"
            );
            $stmt->execute([":usuario" => $usuarioHash, ":ip" => $ipHash]);
        } finally {
            $stmt = $db->prepare("SELECT RELEASE_LOCK(:nombre)");
            $stmt->bindValue(":nombre", $nombreBloqueo, PDO::PARAM_STR);
            $stmt->execute();
        }
    }

    static public function mdlMostrarUsuarios($tabla, $item, $valor)
    {
        /* Solo se permite consultar la tabla de usuarios y por su clave. */
        if ($tabla !== "usuarios" || $item !== "usuario") {
            return null;
        }

        $stmt = Conexion::conectar()->prepare("SELECT * FROM usuarios WHERE usuario = :usuario LIMIT 1");
        $stmt->bindParam(":usuario", $valor, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtenerPorUsuario($usuario)
    {
        $stmt = Conexion::conectar()->prepare("SELECT * FROM usuarios WHERE usuario = :usuario LIMIT 1");
        $stmt->bindParam(":usuario", $usuario, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtener($id)
    {
        $stmt = Conexion::conectar()->prepare("SELECT * FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /*---------------------------------------------
    LISTADO PAGINADO
    ---------------------------------------------*/
    static public function mdlListar($filtros = [])
    {
        $db = Conexion::conectar();

        $where = ["1 = 1"];
        $params = [];

        $busqueda = trim((string)($filtros["busqueda"] ?? ""));
        if ($busqueda !== "") {
            $where[] = "(u.nombre LIKE :b1 OR u.usuario LIKE :b2)";
            $params[":b1"] = "%" . $busqueda . "%";
            $params[":b2"] = "%" . $busqueda . "%";
        }

        $perfil = trim((string)($filtros["perfil"] ?? ""));
        if ($perfil !== "") {
            $where[] = "u.perfil = :perfil";
            $params[":perfil"] = $perfil;
        }

        $estado = $filtros["estado"] ?? "";
        if ($estado !== "" && $estado !== null) {
            $where[] = "u.estado = :estado";
            $params[":estado"] = (int)$estado;
        }

        $sqlWhere = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM usuarios u WHERE " . $sqlWhere);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetchColumn();
        $stmt = null;

        $porPagina = max(1, min(100, (int)($filtros["porPagina"] ?? 15)));
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($paginas, (int)($filtros["pagina"] ?? 1)));
        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT u.id, u.nombre, u.usuario, u.perfil, u.foto, u.fecha, u.estado
             FROM usuarios u WHERE " . $sqlWhere . "
             ORDER BY u.nombre ASC
             LIMIT " . (int)$desde . ", " . (int)$porPagina
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        $datos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;

        return [
            "datos" => $datos,
            "total" => $total,
            "pagina" => $pagina,
            "paginas" => $paginas,
            "porPagina" => $porPagina,
        ];
    }

    /*---------------------------------------------
    ESCRITURA
    ---------------------------------------------*/
    static public function mdlCrear($datos)
    {
        try {
            $stmt = Conexion::conectar()->prepare(
                "INSERT INTO usuarios (nombre, usuario, password, perfil, foto, fecha, estado)
                 VALUES (:nombre, :usuario, :password, :perfil, :foto, NOW(), 1)"
            );
            $stmt->bindValue(":nombre", $datos["nombre"], PDO::PARAM_STR);
            $stmt->bindValue(":usuario", $datos["usuario"], PDO::PARAM_STR);
            $stmt->bindValue(":password", $datos["password"], PDO::PARAM_STR);
            $stmt->bindValue(":perfil", $datos["perfil"], PDO::PARAM_STR);
            $stmt->bindValue(":foto", $datos["foto"], PDO::PARAM_STR);
            $ok = $stmt->execute();
            $id = $ok ? (int)Conexion::conectar()->lastInsertId() : 0;
            $stmt = null;
            return ["ok" => $ok, "id" => $id];
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), "uk_usuarios_usuario") !== false) {
                return ["ok" => false, "msg" => "Ese nombre de usuario ya esta registrado."];
            }
            error_log("Usuarios mdlCrear: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo crear el usuario."];
        }
    }

    static public function mdlEditar($id, $datos)
    {
        try {
            $stmt = Conexion::conectar()->prepare(
                "UPDATE usuarios SET nombre = :nombre, usuario = :usuario, perfil = :perfil
                 WHERE id = :id"
            );
            $stmt->bindValue(":nombre", $datos["nombre"], PDO::PARAM_STR);
            $stmt->bindValue(":usuario", $datos["usuario"], PDO::PARAM_STR);
            $stmt->bindValue(":perfil", $datos["perfil"], PDO::PARAM_STR);
            $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
            $ok = $stmt->execute();
            $stmt = null;
            return ["ok" => $ok];
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), "uk_usuarios_usuario") !== false) {
                return ["ok" => false, "msg" => "Ese nombre de usuario ya esta registrado."];
            }
            error_log("Usuarios mdlEditar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo actualizar el usuario."];
        }
    }

    static public function mdlCambiarEstado($id, $estado)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE usuarios SET estado = :estado WHERE id = :id"
        );
        $stmt->bindValue(":estado", (int)$estado, PDO::PARAM_INT);
        $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return ["ok" => $ok];
    }

    /* Cambia la clave y la deja con el hash actual (password_hash). */
    static public function mdlActualizarPassword($id, $newHash)
    {
        $stmt = Conexion::conectar()->prepare("UPDATE usuarios SET password = :password WHERE id = :id");
        $stmt->bindValue(":password", $newHash, PDO::PARAM_STR);
        $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }

    /*---------------------------------------------
    AYUDAS
    ---------------------------------------------*/

    /* Cantidad de super administradores activos. */
    static public function mdlSuperAdministradoresActivos($excluirId = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) FROM usuarios
             WHERE perfil = 'SuperAdministrador' AND estado = 1 AND id <> :id"
        );
        $stmt->bindValue(":id", (int)$excluirId, PDO::PARAM_INT);
        $stmt->execute();
        $total = (int)$stmt->fetchColumn();
        $stmt = null;
        return $total;
    }

    /* Numero de operaciones registradas por el usuario (auditoria). */
    static public function mdlOperaciones($id)
    {
        $stmt = Conexion::conectar()->prepare("SELECT COUNT(*) FROM auditoria WHERE id_usuario = :id");
        $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
        $stmt->execute();
        $total = (int)$stmt->fetchColumn();
        $stmt = null;
        return $total;
    }
}
