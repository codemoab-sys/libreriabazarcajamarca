<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
PROVEEDORES DE LA LIBRERIA
=============================================*/

class ModeloProveedores
{
    static public function mdlListar($filtros = [])
    {
        $db = Conexion::conectar();

        $busqueda = trim($filtros["busqueda"] ?? "");
        $tipoDocumento = trim($filtros["tipoDocumento"] ?? "");
        $estado = $filtros["estado"] ?? "";
        $orden = $filtros["orden"] ?? "razon_social";
        $pagina = max(1, (int)($filtros["pagina"] ?? 1));
        $porPagina = min(100, max(1, (int)($filtros["porPagina"] ?? 25)));

        $ordenPermitido = [
            "razon_social" => "p.razon_social ASC",
            "razon_social_desc" => "p.razon_social DESC",
            "documento" => "p.numero_documento ASC",
            "reciente" => "p.fecha_alta DESC",
        ];
        $ordenSql = $ordenPermitido[$orden] ?? $ordenPermitido["razon_social"];

        $where = [];
        $params = [];

        if ($busqueda !== "") {
            $where[] = "(p.razon_social LIKE :b1 OR p.nombre_comercial LIKE :b2
                         OR p.numero_documento LIKE :b3 OR p.contacto LIKE :b4)";
            $params[":b1"] = "%" . $busqueda . "%";
            $params[":b2"] = "%" . $busqueda . "%";
            $params[":b3"] = "%" . $busqueda . "%";
            $params[":b4"] = "%" . $busqueda . "%";
        }
        if ($tipoDocumento !== "") {
            $where[] = "p.tipo_documento = :tipoDocumento";
            $params[":tipoDocumento"] = $tipoDocumento;
        }
        if ($estado !== "" && $estado !== null) {
            $where[] = "p.estado = :estado";
            $params[":estado"] = (int)$estado;
        }

        $sqlWhere = $where ? " WHERE " . implode(" AND ", $where) : "";

        $stmt = $db->prepare("SELECT COUNT(*) AS total FROM proveedores p" . $sqlWhere);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)["total"];
        $stmt = null;

        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM compras c WHERE c.id_proveedor = p.id) AS total_compras,
                    (SELECT COALESCE(SUM(c.total),0) FROM compras c
                      WHERE c.id_proveedor = p.id AND c.estado = 'REGISTRADA') AS monto_compras
             FROM proveedores p" . $sqlWhere
            . " ORDER BY " . $ordenSql
            . " LIMIT :desde, :porPagina"
        );
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->bindValue(":desde", $desde, PDO::PARAM_INT);
        $stmt->bindValue(":porPagina", $porPagina, PDO::PARAM_INT);
        $stmt->execute();
        $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;

        return [
            "datos" => $datos,
            "total" => $total,
            "pagina" => $pagina,
            "porPagina" => $porPagina,
            "paginas" => (int)ceil($total / $porPagina),
        ];
    }

    static public function mdlObtener($id)
    {
        $stmt = Conexion::conectar()->prepare("SELECT * FROM proveedores WHERE id = :id");
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtenerPorDocumento($numeroDocumento, $excluirId = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT * FROM proveedores WHERE numero_documento = :numero AND id <> :excluirId LIMIT 1"
        );
        $stmt->bindParam(":numero", $numeroDocumento, PDO::PARAM_STR);
        $stmt->bindParam(":excluirId", $excluirId, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlBuscar($busqueda, $limite = 20)
    {
        $busqueda = trim((string)$busqueda);
        $limite = min(50, max(1, (int)$limite));

        $sql = "SELECT id, razon_social, nombre_comercial, tipo_documento, numero_documento, estado
                FROM proveedores WHERE estado = 1";
        $params = [];

        if ($busqueda !== "") {
            $sql .= " AND (razon_social LIKE :b1 OR nombre_comercial LIKE :b2 OR numero_documento LIKE :b3)";
            $params[":b1"] = "%" . $busqueda . "%";
            $params[":b2"] = "%" . $busqueda . "%";
            $params[":b3"] = $busqueda;
        }
        $sql .= " ORDER BY razon_social ASC LIMIT " . $limite;

        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        return $filas;
    }

    static public function mdlCrear($d)
    {
        $stmt = Conexion::conectar()->prepare(
            "INSERT INTO proveedores
             (razon_social, nombre_comercial, tipo_documento, numero_documento, direccion,
              email, telefono, contacto, observaciones, estado, fecha_alta)
             VALUES
             (:razon_social, :nombre_comercial, :tipo_documento, :numero_documento, :direccion,
              :email, :telefono, :contacto, :observaciones, :estado, NOW())"
        );
        $stmt->bindParam(":razon_social", $d["razon_social"], PDO::PARAM_STR);
        $stmt->bindParam(":nombre_comercial", $d["nombre_comercial"], PDO::PARAM_STR);
        $stmt->bindParam(":tipo_documento", $d["tipo_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":numero_documento", $d["numero_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":direccion", $d["direccion"], PDO::PARAM_STR);
        $stmt->bindParam(":email", $d["email"], PDO::PARAM_STR);
        $stmt->bindParam(":telefono", $d["telefono"], PDO::PARAM_STR);
        $stmt->bindParam(":contacto", $d["contacto"], PDO::PARAM_STR);
        $stmt->bindParam(":observaciones", $d["observaciones"], PDO::PARAM_STR);
        $stmt->bindParam(":estado", $d["estado"], PDO::PARAM_INT);

        if ($stmt->execute()) {
            $id = (int)Conexion::conectar()->lastInsertId();
            $stmt = null;
            return $id;
        }
        $stmt = null;
        return false;
    }

    static public function mdlEditar($d)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE proveedores SET
                razon_social = :razon_social,
                nombre_comercial = :nombre_comercial,
                tipo_documento = :tipo_documento,
                numero_documento = :numero_documento,
                direccion = :direccion,
                email = :email,
                telefono = :telefono,
                contacto = :contacto,
                observaciones = :observaciones,
                estado = :estado
             WHERE id = :id"
        );
        $stmt->bindParam(":id", $d["id"], PDO::PARAM_INT);
        $stmt->bindParam(":razon_social", $d["razon_social"], PDO::PARAM_STR);
        $stmt->bindParam(":nombre_comercial", $d["nombre_comercial"], PDO::PARAM_STR);
        $stmt->bindParam(":tipo_documento", $d["tipo_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":numero_documento", $d["numero_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":direccion", $d["direccion"], PDO::PARAM_STR);
        $stmt->bindParam(":email", $d["email"], PDO::PARAM_STR);
        $stmt->bindParam(":telefono", $d["telefono"], PDO::PARAM_STR);
        $stmt->bindParam(":contacto", $d["contacto"], PDO::PARAM_STR);
        $stmt->bindParam(":observaciones", $d["observaciones"], PDO::PARAM_STR);
        $stmt->bindParam(":estado", $d["estado"], PDO::PARAM_INT);

        if ($stmt->execute()) {
            $stmt = null;
            return true;
        }
        $stmt = null;
        return false;
    }

    static public function mdlCambiarEstado($id, $estado)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE proveedores SET estado = :estado WHERE id = :id"
        );
        $stmt->bindParam(":estado", $estado, PDO::PARAM_INT);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        if ($stmt->execute()) {
            $stmt = null;
            return true;
        }
        $stmt = null;
        return false;
    }

    static public function mdlTieneCompras($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) AS total FROM compras WHERE id_proveedor = :id"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return (int)$fila["total"] > 0;
    }

    static public function mdlResumen()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(estado = 1), 0) AS activos,
                    COALESCE(SUM(tipo_documento = '6'), 0) AS con_ruc
             FROM proveedores"
        );
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila;
    }
}
