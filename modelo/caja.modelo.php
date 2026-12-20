<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
CAJA: APERTURA, MOVIMIENTOS Y CIERRE
=============================================*/

class ModeloCaja
{
    /*---------------------------------------------
    APERTURA ACTUAL (la unica que puede estar ABIERTA)
    ---------------------------------------------*/
    static public function mdlAperturaAbierta()
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT a.*, u.nombre AS responsable
             FROM caja_aperturas a
             LEFT JOIN usuarios u ON u.id = a.id_usuario
             WHERE a.estado = 'ABIERTA'
             ORDER BY a.id DESC
             LIMIT 1"
        );
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtenerApertura($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT a.*, u.nombre AS responsable, uc.nombre AS responsable_cierre
             FROM caja_aperturas a
             LEFT JOIN usuarios u ON u.id = a.id_usuario
             LEFT JOIN usuarios uc ON uc.id = a.id_usuario_cierre
             WHERE a.id = :id"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlAbrir($montoInicial, $idUsuario, $numeroReferencia = '')
    {
        $db = Conexion::conectar();
        try {
            $db->beginTransaction();

            /* Bloqueo para garantizar una sola apertura abierta */
            $stmt = $db->query("SELECT id FROM caja_aperturas WHERE estado = 'ABIERTA' LIMIT 1 FOR UPDATE");
            if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                $db->rollBack();
                return ["ok" => false, "msg" => "Ya existe una caja abierta."];
            }
            $stmt = null;

            $stmt = $db->prepare(
                "INSERT INTO caja_aperturas
                 (id_usuario, fecha_apertura, monto_inicial, numero_referencia, estado)
                 VALUES (:usuario, NOW(), :monto, :referencia, 'ABIERTA')"
            );
            $stmt->bindParam(":usuario", $idUsuario, PDO::PARAM_INT);
            $stmt->bindParam(":monto", $montoInicial);
            $referencia = trim((string)$numeroReferencia);
            $stmt->bindValue(":referencia", $referencia === "" ? null : $referencia,
                $referencia === "" ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->execute();
            $id = (int)$db->lastInsertId();
            $stmt = null;

            $db->commit();
            return ["ok" => true, "id" => $id];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Caja mdlAbrir: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo abrir la caja."];
        }
    }

    static public function mdlCerrar($idApertura, $montoContado, $observaciones, $idUsuario, $esperado)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE caja_aperturas SET
                estado = 'CERRADA',
                id_usuario_cierre = :usuario,
                fecha_cierre = NOW(),
                monto_esperado = :esperado,
                monto_contado = :contado,
                diferencia = :diferencia,
                observaciones = :observaciones
             WHERE id = :id AND estado = 'ABIERTA'"
        );
        $stmt->bindParam(":id", $idApertura, PDO::PARAM_INT);
        $stmt->bindParam(":usuario", $idUsuario, PDO::PARAM_INT);
        $stmt->bindParam(":esperado", $esperado);
        $stmt->bindParam(":contado", $montoContado);
        $diferencia = round($montoContado - $esperado, 2);
        $stmt->bindParam(":diferencia", $diferencia);
        $stmt->bindParam(":observaciones", $observaciones, PDO::PARAM_STR);

        $ok = $stmt->execute();
        $filas = $stmt->rowCount();
        $stmt = null;
        return $ok && $filas > 0;
    }

    /*---------------------------------------------
    REGISTRO DE UN MOVIMIENTO
    $d = [id_apertura, tipo, monto, id_metodo_pago,
          es_efectivo, descripcion, id_venta, id_usuario]
    ---------------------------------------------*/
    static public function mdlRegistrarMovimiento($d, $db = null)
    {
        $db = $db ?: Conexion::conectar();
        $stmt = $db->prepare(
            "INSERT INTO caja_movimientos
             (id_apertura, tipo, monto, id_metodo_pago, es_efectivo, descripcion,
              id_venta, id_usuario, fecha)
             VALUES
             (:id_apertura, :tipo, :monto, :id_metodo_pago, :es_efectivo, :descripcion,
              :id_venta, :id_usuario, NOW())"
        );
        $stmt->bindValue(":id_apertura", (int)$d["id_apertura"], PDO::PARAM_INT);
        $stmt->bindValue(":tipo", (string)$d["tipo"], PDO::PARAM_STR);
        $monto = function_exists("money")
            ? money($d["monto"])
            : number_format((float)$d["monto"], 2, ".", "");
        $stmt->bindValue(":monto", $monto);
        $stmt->bindValue(
            ":id_metodo_pago",
            empty($d["id_metodo_pago"]) ? null : (int)$d["id_metodo_pago"],
            empty($d["id_metodo_pago"]) ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmt->bindValue(":es_efectivo", (int)$d["es_efectivo"], PDO::PARAM_INT);
        $stmt->bindValue(":descripcion", (string)$d["descripcion"], PDO::PARAM_STR);
        $stmt->bindValue(
            ":id_venta",
            empty($d["id_venta"]) ? null : (int)$d["id_venta"],
            empty($d["id_venta"]) ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmt->bindValue(":id_usuario", (int)$d["id_usuario"], PDO::PARAM_INT);

        if ($stmt->execute()) {
            $id = (int)$db->lastInsertId();
            $stmt = null;
            return ["ok" => true, "id" => $id];
        }
        $stmt = null;
        return ["ok" => false, "msg" => "No se pudo registrar el movimiento."];
    }

    /*---------------------------------------------
    RESUMEN DE UNA APERTURA
    ---------------------------------------------*/
    static public function mdlResumen($idApertura)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN tipo = 'INGRESO' THEN monto ELSE 0 END), 0) AS ingresos,
                COALESCE(SUM(CASE WHEN tipo = 'EGRESO' THEN monto ELSE 0 END), 0) AS egresos,
                COALESCE(SUM(CASE WHEN tipo = 'VENTA' THEN monto ELSE 0 END), 0) AS ventas,
                COUNT(DISTINCT CASE WHEN tipo = 'VENTA' AND id_venta IS NOT NULL
                                    THEN id_venta END) AS operaciones,
                COALESCE(SUM(CASE WHEN es_efectivo = 1 AND tipo = 'EGRESO' THEN -monto
                                  WHEN es_efectivo = 1 THEN monto
                                  ELSE 0 END), 0) AS efectivo_mov,
                COALESCE(SUM(CASE WHEN es_efectivo = 0 AND tipo = 'EGRESO' THEN -monto
                                  WHEN es_efectivo = 0 THEN monto
                                  ELSE 0 END), 0) AS digital
             FROM caja_movimientos
             WHERE id_apertura = :id"
        );
        $stmt->bindParam(":id", $idApertura, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila;
    }

    /*---------------------------------------------
    RESUMEN POR METODO DE PAGO
    Desglosa ventas, ingresos y egresos por metodo
    (Efectivo, Yape, Plin, Tarjeta, ...).
    ---------------------------------------------*/
    static public function mdlResumenPorMetodo($idApertura)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT m.id_metodo_pago,
                    mp.nombre AS metodo,
                    mp.es_efectivo,
                    COALESCE(SUM(CASE WHEN m.tipo = 'VENTA' THEN m.monto ELSE 0 END), 0) AS ventas,
                    COALESCE(SUM(CASE WHEN m.tipo = 'INGRESO' THEN m.monto ELSE 0 END), 0) AS ingresos,
                    COALESCE(SUM(CASE WHEN m.tipo = 'EGRESO' THEN m.monto ELSE 0 END), 0) AS egresos
             FROM caja_movimientos m
             LEFT JOIN metodos_pago mp ON mp.id = m.id_metodo_pago
             WHERE m.id_apertura = :id
             GROUP BY m.id_metodo_pago, mp.nombre, mp.es_efectivo
             ORDER BY COALESCE(mp.es_efectivo, 1) DESC, mp.nombre ASC, m.id_metodo_pago ASC"
        );
        $stmt->bindParam(":id", $idApertura, PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;

        foreach ($filas as $i => $fila) {
            $esEfectivo = $fila["es_efectivo"] === null ? 1 : (int)$fila["es_efectivo"];
            if ($fila["metodo"] === null || $fila["metodo"] === "") {
                $filas[$i]["metodo"] = $esEfectivo === 1 ? "Efectivo (sin metodo)" : "Sin metodo";
            }
            $filas[$i]["es_efectivo"] = $esEfectivo;
            $filas[$i]["ventas"] = round((float)$fila["ventas"], 2);
            $filas[$i]["ingresos"] = round((float)$fila["ingresos"], 2);
            $filas[$i]["egresos"] = round((float)$fila["egresos"], 2);
            $filas[$i]["total"] = round(
                (float)$fila["ventas"] + (float)$fila["ingresos"] - (float)$fila["egresos"], 2
            );
        }
        return $filas;
    }

    /*---------------------------------------------
    MOVIMIENTOS PAGINADOS
    $filtros = [id_apertura, tipo, busqueda, pagina, porPagina]
    ---------------------------------------------*/
    static public function mdlListarMovimientos($filtros = [])
    {
        $db = Conexion::conectar();

        $idApertura = (int)($filtros["id_apertura"] ?? 0);
        $tipo = trim($filtros["tipo"] ?? "");
        $busqueda = trim($filtros["busqueda"] ?? "");
        $pagina = max(1, (int)($filtros["pagina"] ?? 1));
        $porPagina = min(100, max(1, (int)($filtros["porPagina"] ?? 25)));

        $where = [];
        $params = [];

        if ($idApertura > 0) {
            $where[] = "m.id_apertura = :apertura";
            $params[":apertura"] = $idApertura;
        }
        if ($tipo !== "") {
            $where[] = "m.tipo = :tipo";
            $params[":tipo"] = $tipo;
        }
        $idMetodo = (int)($filtros["id_metodo_pago"] ?? 0);
        if ($idMetodo > 0) {
            $where[] = "m.id_metodo_pago = :metodo";
            $params[":metodo"] = $idMetodo;
        } elseif ($idMetodo === -1) {
            $where[] = "m.id_metodo_pago IS NULL";
        }
        if ($busqueda !== "") {
            $where[] = "(m.descripcion LIKE :busqueda OR m.tipo LIKE :busqueda2)";
            $params[":busqueda"] = "%" . $busqueda . "%";
            $params[":busqueda2"] = "%" . $busqueda . "%";
        }

        $sqlWhere = $where ? " WHERE " . implode(" AND ", $where) : "";

        $stmt = $db->prepare("SELECT COUNT(*) AS total FROM caja_movimientos m" . $sqlWhere);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)["total"];
        $stmt = null;

        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT m.*, mp.nombre AS metodo_pago, u.nombre AS usuario, a.fecha_apertura
             FROM caja_movimientos m
             LEFT JOIN metodos_pago mp ON mp.id = m.id_metodo_pago
             LEFT JOIN usuarios u ON u.id = m.id_usuario
             LEFT JOIN caja_aperturas a ON a.id = m.id_apertura"
            . $sqlWhere
            . " ORDER BY m.id DESC
               LIMIT :desde, :porPagina"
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

    /*---------------------------------------------
    HISTORIAL DE APERTURAS / CIERRES
    ---------------------------------------------*/
    static public function mdlListarAperturas($filtros = [])
    {
        $db = Conexion::conectar();

        $estado = trim($filtros["estado"] ?? "");
        $pagina = max(1, (int)($filtros["pagina"] ?? 1));
        $porPagina = min(100, max(1, (int)($filtros["porPagina"] ?? 15)));

        $sqlWhere = "";
        $params = [];
        if ($estado !== "") {
            $sqlWhere = " WHERE a.estado = :estado";
            $params[":estado"] = $estado;
        }

        $stmt = $db->prepare("SELECT COUNT(*) AS total FROM caja_aperturas a" . $sqlWhere);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)["total"];
        $stmt = null;

        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT a.*, u.nombre AS responsable, uc.nombre AS responsable_cierre
             FROM caja_aperturas a
             LEFT JOIN usuarios u ON u.id = a.id_usuario
             LEFT JOIN usuarios uc ON uc.id = a.id_usuario_cierre"
            . $sqlWhere
            . " ORDER BY a.id DESC
               LIMIT :desde, :porPagina"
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

    /*---------------------------------------------
    METODOS DE PAGO ACTIVOS (para ingresos/egresos)
    ---------------------------------------------*/
    static public function mdlMetodosPago()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT id, nombre, codigo, tipo, es_efectivo, permite_cambio
             FROM metodos_pago
             WHERE activo = 1
             ORDER BY orden ASC, id ASC"
        );
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        return $filas;
    }

    static public function mdlTieneMovimientos($idApertura)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) AS total FROM caja_movimientos WHERE id_apertura = :id"
        );
        $stmt->bindParam(":id", $idApertura, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return (int)$fila["total"] > 0;
    }
}
