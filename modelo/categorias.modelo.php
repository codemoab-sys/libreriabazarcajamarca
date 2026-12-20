<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
CATEGORIAS DE PRODUCTOS
=============================================*/

class ModeloCategorias
{
    static public function mdlListar($soloActivas = false, $busqueda = "")
    {
        $sql = "SELECT c.*,
                       (SELECT COUNT(*) FROM productos p WHERE p.id_categoria = c.id) AS total_productos
                FROM categorias c";
        $params = [];
        $where = [];

        if ($soloActivas) {
            $where[] = "c.estado = 1";
        }
        if (trim($busqueda) !== "") {
            $where[] = "c.nombre LIKE :busqueda";
            $params[":busqueda"] = "%" . trim($busqueda) . "%";
        }
        if ($where) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY c.nombre ASC";

        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        return $filas;
    }

    static public function mdlObtener($id)
    {
        $stmt = Conexion::conectar()->prepare("SELECT * FROM categorias WHERE id = :id");
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlExiste($nombre, $excluirId = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) AS total FROM categorias
             WHERE nombre = :nombre AND id <> :excluirId"
        );
        $stmt->bindParam(":nombre", $nombre, PDO::PARAM_STR);
        $stmt->bindParam(":excluirId", $excluirId, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return (int)$fila["total"] > 0;
    }

    static public function mdlCrear($nombre)
    {
        $stmt = Conexion::conectar()->prepare(
            "INSERT INTO categorias (nombre, estado, fecha_alta) VALUES (:nombre, 1, NOW())"
        );
        $stmt->bindParam(":nombre", $nombre, PDO::PARAM_STR);
        if ($stmt->execute()) {
            $id = (int)Conexion::conectar()->lastInsertId();
            $stmt = null;
            return $id;
        }
        $stmt = null;
        return false;
    }

    static public function mdlEditar($id, $nombre, $estado)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE categorias SET nombre = :nombre, estado = :estado WHERE id = :id"
        );
        $stmt->bindParam(":nombre", $nombre, PDO::PARAM_STR);
        $stmt->bindParam(":estado", $estado, PDO::PARAM_INT);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        if ($stmt->execute()) {
            $stmt = null;
            return true;
        }
        $stmt = null;
        return false;
    }

    static public function mdlEliminar($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "DELETE FROM categorias WHERE id = :id"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        if ($stmt->execute()) {
            $stmt = null;
            return true;
        }
        $stmt = null;
        return false;
    }
}
