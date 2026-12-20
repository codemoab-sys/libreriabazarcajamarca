<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
CLIENTES DE LA LIBRERIA
=============================================*/

class ModeloClientes
{
    /*---------------------------------------------
    LISTADO CON BUSQUEDA Y PAGINACION
    $filtros = [busqueda, tipoDocumento, estado, orden, pagina, porPagina]
    ---------------------------------------------*/
    static public function mdlListar($filtros = [])
    {
        $db = Conexion::conectar();

        $busqueda = trim($filtros["busqueda"] ?? "");
        $tipoDocumento = trim($filtros["tipoDocumento"] ?? "");
        $estado = $filtros["estado"] ?? "";
        $orden = $filtros["orden"] ?? "nombre";
        $pagina = max(1, (int)($filtros["pagina"] ?? 1));
        $porPagina = min(100, max(1, (int)($filtros["porPagina"] ?? 25)));

        $ordenPermitido = [
            "nombre" => "c.nombre ASC",
            "nombre_desc" => "c.nombre DESC",
            "documento" => "c.numero_documento ASC",
            "reciente" => "c.fecha_alta DESC",
        ];
        $ordenSql = $ordenPermitido[$orden] ?? $ordenPermitido["nombre"];

        $where = [];
        $params = [];

        if ($busqueda !== "") {
            $where[] = "(c.nombre LIKE :busqueda OR c.numero_documento LIKE :busqueda2
                         OR c.email LIKE :busqueda3 OR c.telefono LIKE :busqueda4)";
            $params[":busqueda"] = "%" . $busqueda . "%";
            $params[":busqueda2"] = "%" . $busqueda . "%";
            $params[":busqueda3"] = "%" . $busqueda . "%";
            $params[":busqueda4"] = "%" . $busqueda . "%";
        }
        if ($tipoDocumento !== "") {
            $where[] = "c.tipo_documento = :tipoDocumento";
            $params[":tipoDocumento"] = $tipoDocumento;
        }
        if ($estado !== "" && $estado !== null) {
            $where[] = "c.estado = :estado";
            $params[":estado"] = (int)$estado;
        }

        $sqlWhere = $where ? " WHERE " . implode(" AND ", $where) : "";

        $stmt = $db->prepare("SELECT COUNT(*) AS total FROM clientes c" . $sqlWhere);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)["total"];
        $stmt = null;

        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM ventas v WHERE v.id_cliente = c.id) AS total_ventas
             FROM clientes c" . $sqlWhere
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
        $stmt = Conexion::conectar()->prepare("SELECT * FROM clientes WHERE id = :id");
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtenerPorDocumento($numeroDocumento, $excluirId = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT * FROM clientes WHERE numero_documento = :numero AND id <> :excluirId LIMIT 1"
        );
        $stmt->bindParam(":numero", $numeroDocumento, PDO::PARAM_STR);
        $stmt->bindParam(":excluirId", $excluirId, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /*---------------------------------------------
    BUSQUEDA RAPIDA PARA EL POS
    ---------------------------------------------*/
    static public function mdlBuscarPOS($busqueda, $limite = 20)
    {
        $busqueda = trim((string)$busqueda);
        $limite = min(50, max(1, (int)$limite));

        $sql = "SELECT id, tipo_documento, numero_documento, nombre, direccion, estado
                FROM clientes WHERE estado = 1";
        $params = [];

        if ($busqueda !== "") {
            $sql .= " AND (nombre LIKE :parcial OR numero_documento LIKE :exacto OR direccion LIKE :parcial2)";
            $params[":parcial"] = "%" . $busqueda . "%";
            $params[":exacto"] = $busqueda;
            $params[":parcial2"] = "%" . $busqueda . "%";
        }
        $sql .= " ORDER BY (numero_documento = :ordenExacto) DESC, nombre ASC LIMIT " . $limite;
        $params[":ordenExacto"] = $busqueda;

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
            "INSERT INTO clientes
             (tipo_documento, numero_documento, nombre, direccion, email, telefono, ubigeo,
              observaciones, estado, fecha_alta)
             VALUES
             (:tipo_documento, :numero_documento, :nombre, :direccion, :email, :telefono, :ubigeo,
              :observaciones, :estado, NOW())"
        );
        $stmt->bindParam(":tipo_documento", $d["tipo_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":numero_documento", $d["numero_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":nombre", $d["nombre"], PDO::PARAM_STR);
        $stmt->bindParam(":direccion", $d["direccion"], PDO::PARAM_STR);
        $stmt->bindParam(":email", $d["email"], PDO::PARAM_STR);
        $stmt->bindParam(":telefono", $d["telefono"], PDO::PARAM_STR);
        $stmt->bindParam(":ubigeo", $d["ubigeo"], PDO::PARAM_STR);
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
            "UPDATE clientes SET
                tipo_documento = :tipo_documento,
                numero_documento = :numero_documento,
                nombre = :nombre,
                direccion = :direccion,
                email = :email,
                telefono = :telefono,
                ubigeo = :ubigeo,
                observaciones = :observaciones,
                estado = :estado
             WHERE id = :id"
        );
        $stmt->bindParam(":id", $d["id"], PDO::PARAM_INT);
        $stmt->bindParam(":tipo_documento", $d["tipo_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":numero_documento", $d["numero_documento"], PDO::PARAM_STR);
        $stmt->bindParam(":nombre", $d["nombre"], PDO::PARAM_STR);
        $stmt->bindParam(":direccion", $d["direccion"], PDO::PARAM_STR);
        $stmt->bindParam(":email", $d["email"], PDO::PARAM_STR);
        $stmt->bindParam(":telefono", $d["telefono"], PDO::PARAM_STR);
        $stmt->bindParam(":ubigeo", $d["ubigeo"], PDO::PARAM_STR);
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
            "UPDATE clientes SET estado = :estado WHERE id = :id"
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

    /*---------------------------------------------
    PROTECCION: el cliente "CLIENTE VARIOS" es el
    consumidor final por defecto y nunca se desactiva
    ---------------------------------------------*/
    static public function mdlTieneVentas($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) AS total FROM ventas WHERE id_cliente = :id"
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
             FROM clientes"
        );
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila;
    }
}
