<?php

require_once __DIR__ . "/conexion.php";

class ModeloAuditoria
{
    static public function mdlRegistrar($accion, $tabla = null, $registroId = null, $detalle = null)
    {
        try {
            if (is_array($detalle)) {
                $detalle = json_encode($detalle, JSON_UNESCAPED_UNICODE);
            }
            $idUsuario = isset($_SESSION["id"]) ? (int)$_SESSION["id"] : null;
            $ip = $_SERVER["REMOTE_ADDR"] ?? null;

            $stmt = Conexion::conectar()->prepare(
                "INSERT INTO auditoria (id_usuario, accion, tabla, registro_id, detalle, ip, fecha)
                 VALUES (:id_usuario, :accion, :tabla, :registro_id, :detalle, :ip, NOW())"
            );
            $stmt->bindParam(":id_usuario", $idUsuario, PDO::PARAM_INT);
            $stmt->bindParam(":accion", $accion, PDO::PARAM_STR);
            $stmt->bindParam(":tabla", $tabla, PDO::PARAM_STR);
            $stmt->bindParam(":registro_id", $registroId, PDO::PARAM_INT);
            $stmt->bindParam(":detalle", $detalle, PDO::PARAM_STR);
            $stmt->bindParam(":ip", $ip, PDO::PARAM_STR);
            $stmt->execute();
            $stmt = null;
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    static public function mdlListar($fechaInicial = null, $fechaFinal = null, $limite = 200)
    {
        $sql = "SELECT a.*, u.nombre AS usuario
                FROM auditoria a
                LEFT JOIN usuarios u ON u.id = a.id_usuario";
        $params = [];
        if ($fechaInicial) {
            $sql .= " WHERE a.fecha >= :fechaInicial";
            $params[":fechaInicial"] = $fechaInicial;
        }
        if ($fechaFinal) {
            $sql .= (count($params) ? " AND" : " WHERE") . " a.fecha <= :fechaFinal";
            $params[":fechaFinal"] = $fechaFinal . " 23:59:59";
        }
        $sql .= " ORDER BY a.id DESC LIMIT " . (int)$limite;

        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /*---------------------------------------------
    LISTADO PAGINADO CON FILTROS
    $filtros = [accion, id_usuario, fecha_desde, fecha_hasta,
                busqueda, pagina, porPagina]
    ---------------------------------------------*/
    static public function mdlListarPaginado($filtros = [])
    {
        $db = Conexion::conectar();

        $where = ["1 = 1"];
        $params = [];

        $accion = trim((string)($filtros["accion"] ?? ""));
        if ($accion !== "") {
            $where[] = "a.accion = :accion";
            $params[":accion"] = $accion;
        }

        $idUsuario = (int)($filtros["id_usuario"] ?? 0);
        if ($idUsuario > 0) {
            $where[] = "a.id_usuario = :idUsuario";
            $params[":idUsuario"] = $idUsuario;
        }

        $busqueda = trim((string)($filtros["busqueda"] ?? ""));
        if ($busqueda !== "") {
            $where[] = "(a.detalle LIKE :b1 OR a.tabla LIKE :b2 OR u.nombre LIKE :b3)";
            $params[":b1"] = "%" . $busqueda . "%";
            $params[":b2"] = "%" . $busqueda . "%";
            $params[":b3"] = "%" . $busqueda . "%";
        }

        $desde = trim((string)($filtros["fecha_desde"] ?? ""));
        if ($desde !== "") {
            $where[] = "a.fecha >= :fechaDesde";
            $params[":fechaDesde"] = $desde . " 00:00:00";
        }

        $hasta = trim((string)($filtros["fecha_hasta"] ?? ""));
        if ($hasta !== "") {
            $where[] = "a.fecha <= :fechaHasta";
            $params[":fechaHasta"] = $hasta . " 23:59:59";
        }

        $sqlWhere = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM auditoria a
                               LEFT JOIN usuarios u ON u.id = a.id_usuario
                               WHERE " . $sqlWhere);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetchColumn();
        $stmt = null;

        $porPagina = max(1, min(200, (int)($filtros["porPagina"] ?? 25)));
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($paginas, (int)($filtros["pagina"] ?? 1)));
        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT a.id, a.id_usuario, a.accion, a.tabla, a.registro_id, a.detalle,
                    a.ip, a.fecha, u.nombre AS usuario, u.usuario AS cuenta
             FROM auditoria a
             LEFT JOIN usuarios u ON u.id = a.id_usuario
             WHERE " . $sqlWhere . "
             ORDER BY a.id DESC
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
    ACCIONES REGISTRADAS (para el filtro)
    ---------------------------------------------*/
    static public function mdlAcciones()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT DISTINCT accion FROM auditoria ORDER BY accion ASC"
        );
        $filas = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $stmt = null;
        return $filas;
    }

    /*---------------------------------------------
    USUARIOS QUE HAN GENERADO REGISTROS
    ---------------------------------------------*/
    static public function mdlUsuarios()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT DISTINCT u.id, u.nombre, u.usuario
             FROM auditoria a
             JOIN usuarios u ON u.id = a.id_usuario
             ORDER BY u.nombre ASC"
        );
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;
        return $filas;
    }
}
