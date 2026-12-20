<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
MODELO DE INVENTARIO (KARDEX Y AJUSTES)
=============================================*/

class ModeloInventario
{
    const TIPOS = [
        "INICIAL" => "Stock inicial",
        "ENTRADA_COMPRA" => "Entrada por compra",
        "ANULACION_COMPRA" => "Salida por anulación de compra",
        "SALIDA_VENTA" => "Salida por venta",
        "ANULACION_VENTA" => "Entrada por anulación de venta",
        "AJUSTE" => "Ajuste manual",
    ];

    /*---------------------------------------------
    KARDEX: HISTORIAL DE MOVIMIENTOS
    ---------------------------------------------*/
    static public function mdlKardex($filtros = [])
    {
        $db = Conexion::conectar();

        $where = ["1 = 1"];
        $params = [];

        if (!empty($filtros["id_producto"])) {
            $where[] = "m.id_producto = :id_producto";
            $params[":id_producto"] = (int)$filtros["id_producto"];
        }

        $tipo = (string)($filtros["tipo"] ?? "");
        if (isset(self::TIPOS[$tipo])) {
            $where[] = "m.tipo = :tipo";
            $params[":tipo"] = $tipo;
        }

        $busqueda = trim((string)($filtros["busqueda"] ?? ""));
        if ($busqueda !== "") {
            $where[] = "(p.nombre LIKE :busqueda OR p.codigo LIKE :busqueda2)";
            $params[":busqueda"] = "%" . $busqueda . "%";
            $params[":busqueda2"] = "%" . $busqueda . "%";
        }

        if (!empty($filtros["fecha_desde"])) {
            $where[] = "m.fecha >= :fecha_desde";
            $params[":fecha_desde"] = $filtros["fecha_desde"] . " 00:00:00";
        }

        if (!empty($filtros["fecha_hasta"])) {
            $where[] = "m.fecha <= :fecha_hasta";
            $params[":fecha_hasta"] = $filtros["fecha_hasta"] . " 23:59:59";
        }

        $sqlWhere = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM movimientos m
                              JOIN productos p ON p.id = m.id_producto
                              WHERE " . $sqlWhere);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $porPagina = max(1, min(100, (int)($filtros["porPagina"] ?? 25)));
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($paginas, (int)($filtros["pagina"] ?? 1)));
        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare("SELECT m.id, m.tipo, m.cantidad, m.stock_anterior, m.stock_posterior,
                                     m.referencia_tipo, m.referencia_id, m.detalle, m.fecha,
                                     p.id AS id_producto, p.codigo, p.nombre AS producto,
                                     u.nombre AS usuario
                              FROM movimientos m
                              JOIN productos p ON p.id = m.id_producto
                              JOIN usuarios u ON u.id = m.id_usuario
                              WHERE " . $sqlWhere . "
                              ORDER BY m.id DESC
                              LIMIT " . (int)$desde . ", " . (int)$porPagina);
        $stmt->execute($params);

        return [
            "datos" => $stmt->fetchAll() ?: [],
            "total" => $total,
            "pagina" => $pagina,
            "paginas" => $paginas,
            "porPagina" => $porPagina,
        ];
    }

    /*---------------------------------------------
    EXISTENCIAS (productos con stock actual)
    ---------------------------------------------*/
    static public function mdlExistencias($filtros = [])
    {
        $db = Conexion::conectar();

        $where = ["1 = 1"];
        $params = [];

        $busqueda = trim((string)($filtros["busqueda"] ?? ""));
        if ($busqueda !== "") {
            $where[] = "(p.nombre LIKE :b1 OR p.codigo LIKE :b2 OR p.codigo_barras LIKE :b3)";
            $params[":b1"] = "%" . $busqueda . "%";
            $params[":b2"] = "%" . $busqueda . "%";
            $params[":b3"] = "%" . $busqueda . "%";
        }

        if (!empty($filtros["id_categoria"])) {
            $where[] = "p.id_categoria = :id_categoria";
            $params[":id_categoria"] = (int)$filtros["id_categoria"];
        }

        $alerta = (string)($filtros["alerta"] ?? "");
        if ($alerta === "bajo") {
            $where[] = "p.stock <= p.stock_minimo AND p.estado = 1";
        } elseif ($alerta === "sin") {
            $where[] = "p.stock <= 0 AND p.estado = 1";
        } elseif ($alerta === "ok") {
            $where[] = "p.stock > p.stock_minimo AND p.estado = 1";
        }

        $sqlWhere = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM productos p WHERE " . $sqlWhere);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $porPagina = max(1, min(100, (int)($filtros["porPagina"] ?? 25)));
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($paginas, (int)($filtros["pagina"] ?? 1)));
        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare("SELECT p.id, p.codigo, p.nombre, p.stock, p.stock_minimo,
                                     p.precio_compra, p.precio_venta, p.estado,
                                     p.unidad_medida, c.nombre AS categoria,
                                     (p.stock - p.stock_minimo) AS margen
                              FROM productos p
                              LEFT JOIN categorias c ON c.id = p.id_categoria
                              WHERE " . $sqlWhere . "
                              ORDER BY p.stock ASC, p.nombre ASC
                              LIMIT " . (int)$desde . ", " . (int)$porPagina);
        $stmt->execute($params);

        return [
            "datos" => $stmt->fetchAll() ?: [],
            "total" => $total,
            "pagina" => $pagina,
            "paginas" => $paginas,
            "porPagina" => $porPagina,
        ];
    }

    /*---------------------------------------------
    RESUMEN DE ALERTAS DE STOCK
    ---------------------------------------------*/
    static public function mdlResumen()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT
                COUNT(*) AS productos,
                COALESCE(SUM(stock <= stock_minimo AND estado = 1), 0) AS bajo_stock,
                COALESCE(SUM(stock = 0 AND estado = 1), 0) AS sin_stock,
                COALESCE(SUM(stock < 0 AND estado = 1), 0) AS deben,
                COALESCE(SUM(CASE WHEN estado = 1 THEN stock * precio_compra ELSE 0 END), 0) AS valorizado
             FROM productos"
        );
        return $stmt->fetch() ?: [];
    }

    /*---------------------------------------------
    KARDEX DE UN PRODUCTO
    ---------------------------------------------*/
    static public function mdlMovimientosProducto($idProducto, $limite = 50)
    {
        $limite = min(200, max(1, (int)$limite));

        $stmt = Conexion::conectar()->prepare(
            "SELECT m.id, m.tipo, m.cantidad, m.stock_anterior, m.stock_posterior,
                    m.referencia_tipo, m.referencia_id, m.detalle, m.fecha, u.nombre AS usuario
             FROM movimientos m
             JOIN usuarios u ON u.id = m.id_usuario
             WHERE m.id_producto = :id
             ORDER BY m.id DESC
             LIMIT " . (int)$limite
        );
        $stmt->execute([":id" => (int)$idProducto]);
        return $stmt->fetchAll() ?: [];
    }

    /*---------------------------------------------
    AJUSTE MANUAL (transaccional)
    $delta: positivo suma, negativo resta
    ---------------------------------------------*/
    static public function mdlAjustar($idProducto, $delta, $motivo, $idUsuario)
    {
        $db = Conexion::conectar();

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT id, stock, costo, nombre FROM productos WHERE id = :id FOR UPDATE");
            $stmt->execute([":id" => (int)$idProducto]);
            $producto = $stmt->fetch();

            if (!$producto) {
                $db->rollBack();
                return ["ok" => false, "msg" => "El producto indicado no existe."];
            }

            $anterior = (float)$producto["stock"];
            $posterior = round($anterior + $delta, 3);

            if ($posterior < 0) {
                $db->rollBack();
                return ["ok" => false, "msg" => "El ajuste dejaria el stock en negativo (actual: "
                    . rtrim(rtrim(number_format($anterior, 3, ".", ""), "0"), ".") . ")."];
            }

            /* Un ajuste de stock no cambia el costo promedio del producto. */
            $costo = round((float)$producto["costo"], 4);

            $db->prepare("UPDATE productos
                          SET stock = :stock, fecha_actualizacion = :ahora
                          WHERE id = :id")
               ->execute([
                   ":stock" => $posterior,
                   ":ahora" => date("Y-m-d H:i:s"),
                   ":id" => (int)$idProducto,
               ]);

            $db->prepare("INSERT INTO movimientos
                    (id_producto, tipo, cantidad, costo_unitario, stock_anterior, stock_posterior,
                     costo_anterior, costo_posterior,
                     referencia_tipo, referencia_id, detalle, id_usuario, fecha)
                    VALUES
                    (:id_producto, 'AJUSTE', :cantidad, :costo_unitario, :stock_anterior, :stock_posterior,
                     :costo_anterior, :costo_posterior,
                     'AJUSTE', NULL, :detalle, :id_usuario, NOW())")
               ->execute([
                   ":id_producto" => (int)$idProducto,
                   ":cantidad" => $delta,
                   ":costo_unitario" => $costo,
                   ":stock_anterior" => $anterior,
                   ":stock_posterior" => $posterior,
                   ":costo_anterior" => $costo,
                   ":costo_posterior" => $costo,
                   ":detalle" => mb_substr((string)$motivo, 0, 255),
                   ":id_usuario" => (int)$idUsuario,
               ]);

            $db->commit();
            return [
                "ok" => true,
                "stock_anterior" => $anterior,
                "stock_posterior" => $posterior,
            ];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Inventario mdlAjustar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo registrar el ajuste."];
        }
    }

    /*---------------------------------------------
    PRODUCTO (para el modal de ajuste)
    ---------------------------------------------*/
    static public function mdlProducto($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT p.id, p.codigo, p.nombre, p.stock, p.stock_minimo, p.unidad_medida
             FROM productos p WHERE p.id = :id"
        );
        $stmt->execute([":id" => (int)$id]);
        return $stmt->fetch() ?: null;
    }

    static public function mdlTipos()
    {
        return self::TIPOS;
    }
}
