<?php

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/util.php";

/*=============================================
MODELO DE COMPRAS A PROVEEDORES
Registra la compra (borrador) y, al confirmarla,
incrementa el inventario + genera el kardex.
=============================================*/

class ModeloCompras
{
    const ESTADOS = ["BORRADOR", "REGISTRADA", "ANULADA"];

    /*---------------------------------------------
    LISTAR COMPRAS (paginado)
    ---------------------------------------------*/
    static public function mdlListar($filtros = [])
    {
        $db = Conexion::conectar();

        $where = ["1 = 1"];
        $params = [];

        $busqueda = trim((string)($filtros["busqueda"] ?? ""));
        if ($busqueda !== "") {
            $where[] = "(c.numero_comprobante LIKE :busqueda
                        OR p.razon_social LIKE :busqueda
                        OR p.nombre_comercial LIKE :busqueda
                        OR p.numero_documento LIKE :busqueda)";
            $params[":busqueda"] = "%" . $busqueda . "%";
        }

        $estado = strtoupper(trim((string)($filtros["estado"] ?? "")));
        if (in_array($estado, self::ESTADOS, true)) {
            $where[] = "c.estado = :estado";
            $params[":estado"] = $estado;
        }

        if (!empty($filtros["id_proveedor"])) {
            $where[] = "c.id_proveedor = :id_proveedor";
            $params[":id_proveedor"] = (int)$filtros["id_proveedor"];
        }

        if (!empty($filtros["fecha_desde"])) {
            $where[] = "c.fecha >= :fecha_desde";
            $params[":fecha_desde"] = $filtros["fecha_desde"];
        }

        if (!empty($filtros["fecha_hasta"])) {
            $where[] = "c.fecha <= :fecha_hasta";
            $params[":fecha_hasta"] = $filtros["fecha_hasta"];
        }

        $sqlWhere = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM compras c
                              JOIN proveedores p ON p.id = c.id_proveedor
                              WHERE " . $sqlWhere);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $porPagina = max(1, min(100, (int)($filtros["porPagina"] ?? 15)));
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($paginas, (int)($filtros["pagina"] ?? 1)));
        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare("SELECT c.id, c.fecha, c.tipo_comprobante, c.numero_comprobante,
                                     c.subtotal, c.igv, c.total, c.forma_pago, c.estado,
                                     c.observaciones, c.fecha_registro,
                                     p.razon_social AS proveedor, p.numero_documento AS proveedor_documento,
                                     u.nombre AS responsable,
                                     (SELECT COUNT(*) FROM compra_detalle cd WHERE cd.id_compra = c.id) AS items,
                                     CASE WHEN c.forma_pago = 'CREDITO' AND c.estado = 'REGISTRADA'
                                          THEN GREATEST(c.total - COALESCE(
                                              (SELECT SUM(cp.monto) FROM compra_pagos cp
                                               WHERE cp.id_compra = c.id), 0), 0)
                                          ELSE 0 END AS saldo
                              FROM compras c
                              JOIN proveedores p ON p.id = c.id_proveedor
                              JOIN usuarios u ON u.id = c.id_usuario
                              WHERE " . $sqlWhere . "
                              ORDER BY c.id DESC
                              LIMIT " . (int)$desde . ", " . (int)$porPagina);
        $stmt->execute($params);
        $datos = $stmt->fetchAll() ?: [];

        return [
            "datos" => $datos,
            "total" => $total,
            "pagina" => $pagina,
            "paginas" => $paginas,
            "porPagina" => $porPagina,
        ];
    }

    /*---------------------------------------------
    OBTENER COMPRA CON DETALLE
    ---------------------------------------------*/
    static public function mdlObtener($id)
    {
        $db = Conexion::conectar();

        $stmt = $db->prepare("SELECT c.*, p.razon_social AS proveedor,
                                     p.tipo_documento AS proveedor_tipo_doc,
                                     p.numero_documento AS proveedor_documento,
                                     p.direccion AS proveedor_direccion,
                                     p.email AS proveedor_email,
                                     p.telefono AS proveedor_telefono,
                                     u.nombre AS responsable
                              FROM compras c
                              JOIN proveedores p ON p.id = c.id_proveedor
                              JOIN usuarios u ON u.id = c.id_usuario
                              WHERE c.id = :id");
        $stmt->execute([":id" => (int)$id]);
        $compra = $stmt->fetch();

        if (!$compra) {
            return null;
        }

        $stmt = $db->prepare("SELECT cd.id, cd.id_producto, cd.producto_nombre,
                                     cd.id_presentacion, cd.presentacion_nombre, cd.factor,
                                     cd.cantidad, cd.costo_unitario, cd.descuento, cd.subtotal,
                                     pr.codigo, pr.unidad_medida, pr.stock,
                                     pr.estado AS producto_estado
                              FROM compra_detalle cd
                              LEFT JOIN productos pr ON pr.id = cd.id_producto
                              WHERE cd.id_compra = :id
                              ORDER BY cd.id ASC");
        $stmt->execute([":id" => (int)$id]);

        $compra["detalle"] = $stmt->fetchAll() ?: [];
        return $compra;
    }

    /*---------------------------------------------
    EXISTENCIA DE NUMERO DE COMPROBANTE
    ---------------------------------------------*/
    static public function mdlExisteNumero($idProveedor, $tipo, $numero, $idExcluir = 0)
    {
        if (trim((string)$numero) === "") {
            return false;
        }

        $db = Conexion::conectar();
        $sql = "SELECT id FROM compras
                WHERE id_proveedor = :id_proveedor
                  AND tipo_comprobante = :tipo
                  AND numero_comprobante = :numero";
        $params = [
            ":id_proveedor" => (int)$idProveedor,
            ":tipo" => $tipo,
            ":numero" => $numero,
        ];

        if ((int)$idExcluir > 0) {
            $sql .= " AND id <> :id_excluir";
            $params[":id_excluir"] = (int)$idExcluir;
        }

        $stmt = $db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }

    /*---------------------------------------------
    CREAR O ACTUALIZAR (cabecera + detalle)
    Solo cuando la compra esta en BORRADOR.
    ---------------------------------------------*/
    static public function mdlGuardar($datos, $detalle, $idUsuario)
    {
        $db = Conexion::conectar();
        $id = (int)($datos["id"] ?? 0);

        try {
            $db->beginTransaction();

            if ($id > 0) {
                $stmt = $db->prepare("SELECT id, estado FROM compras WHERE id = :id FOR UPDATE");
                $stmt->execute([":id" => $id]);
                $actual = $stmt->fetch();

                if (!$actual) {
                    $db->rollBack();
                    return ["ok" => false, "msg" => "La compra indicada no existe."];
                }
                if ($actual["estado"] !== "BORRADOR") {
                    $db->rollBack();
                    return ["ok" => false, "msg" => "Solo se pueden editar compras en estado BORRADOR."];
                }

                $stmt = $db->prepare("UPDATE compras
                        SET id_proveedor = :id_proveedor,
                            tipo_comprobante = :tipo_comprobante,
                            numero_comprobante = :numero_comprobante,
                            fecha = :fecha,
                            subtotal = :subtotal,
                            igv = :igv,
                            total = :total,
                            forma_pago = :forma_pago,
                            observaciones = :observaciones
                        WHERE id = :id AND estado = 'BORRADOR'");
                $stmt->execute([
                    ":id_proveedor" => (int)$datos["id_proveedor"],
                    ":tipo_comprobante" => $datos["tipo_comprobante"],
                    ":numero_comprobante" => $datos["numero_comprobante"],
                    ":fecha" => $datos["fecha"],
                    ":subtotal" => $datos["subtotal"],
                    ":igv" => $datos["igv"],
                    ":total" => $datos["total"],
                    ":forma_pago" => $datos["forma_pago"],
                    ":observaciones" => $datos["observaciones"],
                    ":id" => $id,
                ]);
            } else {
                $stmt = $db->prepare("INSERT INTO compras
                        (id_proveedor, tipo_comprobante, numero_comprobante, fecha,
                         subtotal, igv, total, forma_pago, estado, observaciones, id_usuario)
                        VALUES
                        (:id_proveedor, :tipo_comprobante, :numero_comprobante, :fecha,
                         :subtotal, :igv, :total, :forma_pago, 'BORRADOR', :observaciones, :id_usuario)");
                $stmt->execute([
                    ":id_proveedor" => (int)$datos["id_proveedor"],
                    ":tipo_comprobante" => $datos["tipo_comprobante"],
                    ":numero_comprobante" => $datos["numero_comprobante"],
                    ":fecha" => $datos["fecha"],
                    ":subtotal" => $datos["subtotal"],
                    ":igv" => $datos["igv"],
                    ":total" => $datos["total"],
                    ":forma_pago" => $datos["forma_pago"],
                    ":observaciones" => $datos["observaciones"],
                    ":id_usuario" => (int)$idUsuario,
                ]);
                $id = (int)$db->lastInsertId();
            }

            /* Detalle: se reemplaza por completo */
            $stmt = $db->prepare("DELETE FROM compra_detalle WHERE id_compra = :id");
            $stmt->execute([":id" => $id]);

        $stmt = $db->prepare("INSERT INTO compra_detalle
            (id_compra, id_producto, producto_nombre, id_presentacion, presentacion_nombre, factor,
             cantidad, costo_unitario, valor_unitario, descuento, igv, subtotal)
            VALUES
            (:id_compra, :id_producto, :producto_nombre, :id_presentacion, :presentacion_nombre, :factor,
             :cantidad, :costo_unitario, :valor_unitario, :descuento, :igv, :subtotal)");

        foreach ($detalle as $linea) {
            $stmt->execute([
                ":id_compra" => $id,
                ":id_producto" => $linea["id_producto"],
                ":producto_nombre" => $linea["producto_nombre"],
                ":id_presentacion" => $linea["id_presentacion"] ?? null,
                ":presentacion_nombre" => $linea["presentacion_nombre"] ?? null,
                ":factor" => $linea["factor"] ?? null,
                ":cantidad" => $linea["cantidad"],
                ":costo_unitario" => $linea["costo_unitario"],
                ":valor_unitario" => $linea["valor_unitario"],
                ":descuento" => $linea["descuento"],
                ":igv" => $linea["igv"],
                ":subtotal" => $linea["subtotal"],
            ]);
        }

            $db->commit();
            return ["ok" => true, "id" => $id];

        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Compras mdlGuardar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo guardar la compra (posible duplicado)."];
        }
    }

    /*---------------------------------------------
    CONFIRMAR: incrementa stock y genera kardex
    Protegido contra doble confirmacion.
    ---------------------------------------------*/
    static public function mdlRegistrar($id, $idUsuario)
    {
        $db = Conexion::conectar();

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT id, estado FROM compras WHERE id = :id FOR UPDATE");
            $stmt->execute([":id" => (int)$id]);
            $compra = $stmt->fetch();

            if (!$compra) {
                $db->rollBack();
                return ["ok" => false, "msg" => "La compra indicada no existe."];
            }
            if ($compra["estado"] === "REGISTRADA") {
                $db->rollBack();
                return ["ok" => false, "duplicado" => true,
                        "msg" => "La compra ya fue registrada anteriormente (duplicado evitado)."];
            }
            if ($compra["estado"] !== "BORRADOR") {
                $db->rollBack();
                return ["ok" => false, "msg" => "Solo se pueden registrar compras en estado BORRADOR."];
            }

            $stmt = $db->prepare("UPDATE compras SET estado = 'REGISTRADA'
                                  WHERE id = :id AND estado = 'BORRADOR'");
            $stmt->execute([":id" => (int)$id]);

            $stmt = $db->prepare("SELECT id, id_producto, producto_nombre, presentacion_nombre,
                                         cantidad, costo_unitario, factor
                                  FROM compra_detalle WHERE id_compra = :id");
            $stmt->execute([":id" => (int)$id]);
            $lineas = $stmt->fetchAll() ?: [];

            foreach ($lineas as $linea) {
                if (!$linea["id_producto"]) {
                    continue; /* producto eliminado: no hay stock que actualizar */
                }

                /* Unidad de compra: si tiene presentacion, cantidad y costo
                   se capturaron en esa unidad (ej. 5 PAQUETE) y el stock
                   entra en UNIDADES BASE (5 x factor = 2500 hojas). El costo
                   unitario que recibe mdlMoverStock es CON IGV por unidad
                   base, de ahi que se divida entre el factor. */
                $factor = (float)($linea["factor"] ?? 1);
                if ($factor <= 0) {
                    $factor = 1.0;
                }
                $cantidadBase = round((float)$linea["cantidad"] * $factor, 3);
                $costoBase = (float)$linea["costo_unitario"] / $factor;

                $detalleMov = "Compra #" . (int)$id . " - " . $linea["producto_nombre"]
                    . (!empty($linea["presentacion_nombre"])
                        ? " (" . $linea["presentacion_nombre"] . ")" : "");

                self::mdlMoverStock($db, (int)$linea["id_producto"], $cantidadBase,
                    +1, "ENTRADA_COMPRA", "COMPRA", (int)$id,
                    $detalleMov, (int)$idUsuario, $costoBase);
            }

            $db->commit();
            return ["ok" => true, "id" => (int)$id];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Compras mdlRegistrar: " . $e->getMessage());
            if ($e instanceof PDOException) {
                return ["ok" => false, "msg" => "No se pudo registrar la compra."];
            }
            return ["ok" => false, "msg" => $e->getMessage() ?: "No se pudo registrar la compra."];
        }
    }

    /*---------------------------------------------
    ANULAR: reversa el stock y conserva el historial
    ---------------------------------------------*/
    static public function mdlAnular($id, $motivo, $idUsuario)
    {
        $db = Conexion::conectar();

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT id, estado FROM compras WHERE id = :id FOR UPDATE");
            $stmt->execute([":id" => (int)$id]);
            $compra = $stmt->fetch();

            if (!$compra) {
                $db->rollBack();
                return ["ok" => false, "msg" => "La compra indicada no existe."];
            }
            if ($compra["estado"] === "ANULADA") {
                $db->rollBack();
                return ["ok" => false, "duplicado" => true, "msg" => "La compra ya fue anulada."];
            }
            if ($compra["estado"] !== "REGISTRADA") {
                $db->rollBack();
                return ["ok" => false, "msg" => "Solo se pueden anular compras REGISTRADAS."];
            }

            $stmt = $db->prepare("SELECT id, id_producto, producto_nombre, cantidad, factor
                                  FROM compra_detalle WHERE id_compra = :id");
            $stmt->execute([":id" => (int)$id]);
            $lineas = $stmt->fetchAll() ?: [];

            foreach ($lineas as $linea) {
                if (!$linea["id_producto"]) {
                    continue;
                }

                /* La reversa es en UNIDADES BASE (cantidad x factor) */
                $factor = (float)($linea["factor"] ?? 1);
                if ($factor <= 0) {
                    $factor = 1.0;
                }
                $cantidadBase = round((float)$linea["cantidad"] * $factor, 3);
                $stmtStock = $db->prepare("SELECT stock FROM productos WHERE id = :id FOR UPDATE");
                $stmtStock->execute([":id" => (int)$linea["id_producto"]]);
                $producto = $stmtStock->fetch();

                if (!$producto) {
                    $db->rollBack();
                    return ["ok" => false, "msg" => "El producto '" . $linea["producto_nombre"] . "' ya no existe."];
                }

                if ((float)$producto["stock"] < $cantidadBase) {
                    $db->rollBack();
                    return ["ok" => false, "msg" => "No se puede anular: '"
                        . $linea["producto_nombre"] . "' solo tiene "
                        . rtrim(rtrim(number_format((float)$producto["stock"], 3, ".", ""), "0"), ".")
                        . " en stock y la compra le ingreso "
                        . rtrim(rtrim(number_format($cantidadBase, 3, ".", ""), "0"), ".") . "."];
                }

                self::mdlMoverStock($db, (int)$linea["id_producto"], $cantidadBase,
                    -1, "ANULACION_COMPRA", "COMPRA", (int)$id,
                    "Anulacion de compra #" . (int)$id . ($motivo !== "" ? " - " . $motivo : ""),
                    (int)$idUsuario, 0);
            }

            $stmt = $db->prepare("UPDATE compras SET estado = 'ANULADA'
                                  WHERE id = :id AND estado = 'REGISTRADA'");
            $stmt->execute([":id" => (int)$id]);

            /* Compra anulada: no debe nada; se eliminan sus pagos */
            $db->prepare("DELETE FROM compra_pagos WHERE id_compra = :id")
               ->execute([":id" => (int)$id]);

            $db->commit();
            return ["ok" => true, "id" => (int)$id];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Compras mdlAnular: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo anular la compra."];
        }
    }

    /*---------------------------------------------
    ELIMINAR BORRADOR
    ---------------------------------------------*/
    static public function mdlEliminar($id)
    {
        $db = Conexion::conectar();

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT estado FROM compras WHERE id = :id FOR UPDATE");
            $stmt->execute([":id" => (int)$id]);
            $compra = $stmt->fetch();

            if (!$compra) {
                $db->rollBack();
                return ["ok" => false, "msg" => "La compra indicada no existe."];
            }
            if ($compra["estado"] !== "BORRADOR") {
                $db->rollBack();
                return ["ok" => false, "msg" => "Solo se pueden eliminar borradores."];
            }

            $stmt = $db->prepare("DELETE FROM compras WHERE id = :id AND estado = 'BORRADOR'");
            $stmt->execute([":id" => (int)$id]);

            $db->commit();
            return ["ok" => true];

        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Compras mdlEliminar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo eliminar la compra."];
        }
    }

    /*---------------------------------------------
    UTILIDADES
    ---------------------------------------------*/
    static public function mdlEstados()
    {
        return self::ESTADOS;
    }

    /*---------------------------------------------
    CUENTAS POR PAGAR (compras a credito)
    CONTADO se considera pagado al registrarse; el saldo
    solo aplica a REGISTRADA con forma_pago CREDITO.
    ---------------------------------------------*/
    static public function mdlPagos($idCompra)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT cp.id, cp.fecha, cp.monto, cp.metodo, cp.referencia, u.nombre AS usuario
             FROM compra_pagos cp
             LEFT JOIN usuarios u ON u.id = cp.id_usuario
             WHERE cp.id_compra = :id
             ORDER BY cp.fecha ASC, cp.id ASC"
        );
        $stmt->execute([":id" => (int)$idCompra]);
        return $stmt->fetchAll() ?: [];
    }

    static public function mdlSaldoCompra($compra)
    {
        if (!is_array($compra)) {
            return 0.0;
        }
        if (($compra["estado"] ?? "") !== "REGISTRADA"
            || strtoupper((string)($compra["forma_pago"] ?? "")) !== "CREDITO") {
            return 0.0;
        }

        $stmt = Conexion::conectar()->prepare(
            "SELECT COALESCE(SUM(monto), 0) FROM compra_pagos WHERE id_compra = :id"
        );
        $stmt->execute([":id" => (int)$compra["id"]]);
        $pagado = (float)$stmt->fetchColumn();

        return max(0, round((float)$compra["total"] - $pagado, 2));
    }

    /* Registra un pago parcial (transaccion, valida contra el saldo) */
    static public function mdlRegistrarPago($idCompra, $fecha, $monto, $metodo, $referencia, $idUsuario)
    {
        $db = Conexion::conectar();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                "SELECT id, total, forma_pago, estado FROM compras WHERE id = :id FOR UPDATE"
            );
            $stmt->execute([":id" => (int)$idCompra]);
            $compra = $stmt->fetch();

            if (!$compra) {
                $db->rollBack();
                return ["ok" => false, "msg" => "La compra indicada no existe."];
            }
            if ($compra["estado"] !== "REGISTRADA") {
                $db->rollBack();
                return ["ok" => false, "msg" => "Solo se registran pagos de compras registradas."];
            }
            if (strtoupper((string)$compra["forma_pago"]) !== "CREDITO") {
                $db->rollBack();
                return ["ok" => false, "msg" => "Esta compra es de CONTADO: no tiene saldo pendiente."];
            }

            $stmt = $db->prepare(
                "SELECT COALESCE(SUM(monto), 0) FROM compra_pagos WHERE id_compra = :id"
            );
            $stmt->execute([":id" => (int)$idCompra]);
            $pagado = (float)$stmt->fetchColumn();
            $saldo = round((float)$compra["total"] - $pagado, 2);

            if ($monto <= 0) {
                $db->rollBack();
                return ["ok" => false, "msg" => "El monto del pago debe ser mayor a cero."];
            }
            if (round($monto - $saldo, 2) > 0.005) {
                $db->rollBack();
                return ["ok" => false, "msg" => "El pago (S/ " . number_format($monto, 2, ".", "")
                    . ") supera el saldo pendiente (S/ " . number_format($saldo, 2, ".", "") . ")."];
            }

            $stmt = $db->prepare(
                "INSERT INTO compra_pagos (id_compra, fecha, monto, metodo, referencia, id_usuario)
                 VALUES (:id_compra, :fecha, :monto, :metodo, :referencia, :usuario)"
            );
            $stmt->execute([
                ":id_compra" => (int)$idCompra,
                ":fecha" => $fecha,
                ":monto" => round($monto, 2),
                ":metodo" => $metodo,
                ":referencia" => $referencia !== "" ? $referencia : null,
                ":usuario" => (int)$idUsuario,
            ]);

            $db->commit();
            return ["ok" => true, "id" => (int)$db->lastInsertId(),
                    "saldo" => round($saldo - round($monto, 2), 2)];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Compras mdlRegistrarPago: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo registrar el pago."];
        }
    }

    /*---------------------------------------------
    OBTENER PRODUCTOS POR IDS (validacion del detalle)
    ---------------------------------------------*/
    static public function mdlObtenerProductos(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map("intval", $ids))));
        if (!$ids) {
            return [];
        }

        $marcas = [];
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $clave = ":p" . $i;
            $placeholders[] = $clave;
            $marcas[$clave] = $id;
        }

        $stmt = Conexion::conectar()->prepare(
            "SELECT id, codigo, nombre, unidad_medida, stock, precio_compra, estado
             FROM productos WHERE id IN (" . implode(", ", $placeholders) . ")"
        );
        $stmt->execute($marcas);
        return $stmt->fetchAll() ?: [];
    }

    /*---------------------------------------------
    BUSQUEDA DE PRODUCTOS PARA EL DETALLE
    ---------------------------------------------*/
    static public function mdlBuscarProductos($busqueda, $limite = 20)
    {
        $busqueda = trim((string)$busqueda);
        $limite = min(50, max(1, (int)$limite));

        $sql = "SELECT p.id, p.codigo, p.codigo_barras, p.nombre, p.unidad_medida,
                       p.precio_compra, p.precio_venta, p.stock, p.stock_minimo, p.estado
                FROM productos p";
        $params = [];

        if ($busqueda !== "") {
            $sql .= " WHERE p.estado = 1
                      AND (p.codigo_barras = :exacto OR p.codigo = :exacto2
                           OR p.nombre LIKE :parcial OR p.codigo LIKE :parcial2)";
            $params[":exacto"] = $busqueda;
            $params[":exacto2"] = $busqueda;
            $params[":parcial"] = "%" . $busqueda . "%";
            $params[":parcial2"] = "%" . $busqueda . "%";
        } else {
            $sql .= " WHERE p.estado = 1";
        }

        $sql .= " ORDER BY (p.codigo_barras = :ordenExacto) DESC, (p.codigo = :ordenExacto2) DESC,
                          p.nombre ASC LIMIT " . (int)$limite;
        $params[":ordenExacto"] = $busqueda;
        $params[":ordenExacto2"] = $busqueda;

        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll() ?: [];

        /* Presentaciones de los productos encontrados (unidad de compra) */
        $ids = array_column($filas, "id");
        $presentaciones = [];
        if ($ids) {
            $placeholders = implode(",", array_fill(0, count(array_unique($ids)), "?"));
            $stmtPres = Conexion::conectar()->prepare(
                "SELECT id, id_producto, nombre, factor, precio_venta
                 FROM producto_presentaciones
                 WHERE estado = 1 AND id_producto IN (" . $placeholders . ")
                 ORDER BY orden ASC, id ASC"
            );
            $unicos = array_values(array_unique(array_map("intval", $ids)));
            foreach ($unicos as $i => $id) {
                $stmtPres->bindValue($i + 1, $id, PDO::PARAM_INT);
            }
            $stmtPres->execute();
            foreach ($stmtPres->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $presentaciones[(int)$fila["id_producto"]][] = $fila;
            }
            $stmtPres = null;
        }

        foreach ($filas as &$fila) {
            $fila["presentaciones"] = $presentaciones[(int)$fila["id"]] ?? [];
        }
        unset($fila);
        $stmt = null;
        return $filas;
    }

    static public function mdlResumen()
    {
        $db = Conexion::conectar();
        $stmt = $db->query("SELECT
                COUNT(*) AS total,
                COALESCE(SUM(estado = 'BORRADOR'), 0) AS borradores,
                COALESCE(SUM(estado = 'REGISTRADA'), 0) AS registradas,
                COALESCE(SUM(estado = 'ANULADA'), 0) AS anuladas,
                COALESCE(SUM(CASE WHEN estado = 'REGISTRADA' THEN total ELSE 0 END), 0) AS monto_registradas
            FROM compras");
        return $stmt->fetch() ?: [];
    }

    /*---------------------------------------------
    MOVIMIENTO DE STOCK + KARDX (dentro de transaccion)
    $signo: +1 entrada, -1 salida
    $costo: costo unitario de compra CON IGV (0 si no aplica)

    El costo del producto es un PROMEDIO PONDERADO (sin IGV):
      - al entrar mercaderia se recalcula el promedio;
      - al salir (venta) el promedio no cambia;
      - al anular una compra se restaura el promedio anterior.
    Cada movimiento guarda el costo vigente antes y despues, de modo que
    el kardex permite auditar la valorizacion del inventario.
    ---------------------------------------------*/
    private static function mdlMoverStock($db, $idProducto, $cantidad, $signo, $tipo,
                                          $refTipo, $refId, $detalle, $idUsuario, $costo)
    {
        if ($cantidad <= 0) {
            throw new Exception("La cantidad debe ser mayor a cero.");
        }

        $stmt = $db->prepare("SELECT stock, costo FROM productos WHERE id = :id FOR UPDATE");
        $stmt->execute([":id" => $idProducto]);
        $producto = $stmt->fetch();

        if (!$producto) {
            throw new Exception("El producto indicado ya no existe.");
        }

        $anterior = (float)$producto["stock"];
        $posterior = round($anterior + ($signo * $cantidad), 3);

        if ($posterior < 0) {
            throw new Exception("Stock insuficiente para el producto id " . $idProducto . ".");
        }

        $costoAnterior = round((float)$producto["costo"], 4);
        $costoPosterior = $costoAnterior;
        $costoUnitario = $costoAnterior;

        $campos = ["stock" => $posterior];

        if ($signo > 0) {
            /* Entrada de mercaderia: recalcula el promedio ponderado */
            $costoBase = round($costo / factorIgv(), 4);
            if ($anterior > 0) {
                $costoPosterior = round(
                    (($anterior * $costoAnterior) + ($cantidad * $costoBase)) / $posterior, 4
                );
            } else {
                $costoPosterior = $costoBase;
            }
            $costoUnitario = $costoBase;
            $campos["costo"] = $costoPosterior;
            if ($costo > 0) {
                $campos["precio_compra"] = round($costo, 4);
            }
        } elseif ($tipo === "ANULACION_COMPRA") {
            /* Anulacion de compra: se restaura el promedio que habia
               antes de esa compra (queda registrado en el kardex). */
            $stmtOrig = $db->prepare(
                "SELECT costo_anterior FROM movimientos
                 WHERE id_producto = :idp AND tipo = 'ENTRADA_COMPRA'
                   AND referencia_tipo = :rt AND referencia_id = :rid
                 ORDER BY id DESC LIMIT 1"
            );
            $stmtOrig->execute([
                ":idp" => $idProducto,
                ":rt" => $refTipo,
                ":rid" => $refId,
            ]);
            $original = $stmtOrig->fetch();
            $stmtOrig = null;

            if ($original) {
                $costoPosterior = round((float)$original["costo_anterior"], 4);
                $costoUnitario = $costoPosterior;
                $campos["costo"] = $costoPosterior;
            }
        }

        $campos["fecha_actualizacion"] = date("Y-m-d H:i:s");

        $sets = [];
        $params = [];
        foreach ($campos as $columna => $valor) {
            $sets[] = $columna . " = :" . $columna;
            $params[":" . $columna] = $valor;
        }
        $params[":id"] = $idProducto;

        $db->prepare("UPDATE productos SET " . implode(", ", $sets) . " WHERE id = :id")
           ->execute($params);

        $db->prepare("INSERT INTO movimientos
                (id_producto, tipo, cantidad, costo_unitario, stock_anterior, stock_posterior,
                 costo_anterior, costo_posterior,
                 referencia_tipo, referencia_id, detalle, id_usuario, fecha)
                VALUES
                (:id_producto, :tipo, :cantidad, :costo_unitario, :stock_anterior, :stock_posterior,
                 :costo_anterior, :costo_posterior,
                 :referencia_tipo, :referencia_id, :detalle, :id_usuario, NOW())")
           ->execute([
               ":id_producto" => $idProducto,
               ":tipo" => $tipo,
               ":cantidad" => $signo > 0 ? $cantidad : -$cantidad,
               ":costo_unitario" => $costoUnitario,
               ":stock_anterior" => $anterior,
               ":stock_posterior" => $posterior,
               ":costo_anterior" => $costoAnterior,
               ":costo_posterior" => $costoPosterior,
               ":referencia_tipo" => $refTipo,
               ":referencia_id" => $refId,
               ":detalle" => mb_substr((string)$detalle, 0, 255),
               ":id_usuario" => $idUsuario,
           ]);
    }
}
