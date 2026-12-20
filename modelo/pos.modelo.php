<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
MODELO POS (VENTAS)
=============================================*/

class ModeloPOS
{
    const ESTADOS = ["CONFIRMADA", "ANULADA"];

    /*---------------------------------------------
    BUSQUEDA DE PRODUCTOS PARA EL POS
    ---------------------------------------------*/
    static public function mdlBuscarProductos($busqueda, $limite = 20)
    {
        $busqueda = trim((string)$busqueda);
        $limite = min(200, max(1, (int)$limite));

        $sql = "SELECT p.id, p.codigo, p.codigo_barras, p.nombre, p.unidad_medida,
                       p.precio_venta, p.stock, p.stock_minimo, p.tipo_igv, p.imagen,
                       c.nombre AS categoria
                FROM productos p
                LEFT JOIN categorias c ON c.id = p.id_categoria
                WHERE p.estado = 1";
        $params = [];

        if ($busqueda !== "") {
            $sql .= " AND (p.codigo_barras = :exacto OR p.codigo = :exacto2
                          OR p.nombre LIKE :parcial OR p.codigo LIKE :parcial2)";
            $params[":exacto"] = $busqueda;
            $params[":exacto2"] = $busqueda;
            $params[":parcial"] = "%" . $busqueda . "%";
            $params[":parcial2"] = "%" . $busqueda . "%";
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

        /* Presentaciones de los productos encontrados (si las tienen) */
        $presentaciones = ModeloPOS::mdlPresentacionesDeProductos(
            array_column($filas, "id")
        );
        foreach ($filas as &$fila) {
            $id = (int)$fila["id"];
            $fila["presentaciones"] = $presentaciones[$id] ?? [];
        }
        unset($fila);

        return $filas;
    }

    /*---------------------------------------------
    PRESENTACIONES DE UN CONJUNTO DE PRODUCTOS
    ---------------------------------------------*/
    private static function mdlPresentacionesDeProductos($ids)
    {
        $ids = array_values(array_unique(array_map("intval", (array)$ids)));
        $ids = array_filter($ids, function ($id) { return $id > 0; });
        if (!$ids) {
            return [];
        }

        $placeholders = implode(",", array_fill(0, count($ids), "?"));
        $stmt = Conexion::conectar()->prepare(
            "SELECT id, id_producto, nombre, unidad_medida, factor, precio_venta
             FROM producto_presentaciones
             WHERE estado = 1 AND id_producto IN (" . $placeholders . ")
             ORDER BY orden ASC, id ASC"
        );
        foreach ($ids as $i => $id) {
            $stmt->bindValue($i + 1, $id, PDO::PARAM_INT);
        }
        $stmt->execute();

        $resultado = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $resultado[(int)$fila["id_producto"]][] = $fila;
        }
        $stmt = null;
        return $resultado;
    }

    /*---------------------------------------------
    METODOS DE PAGO ACTIVOS
    ---------------------------------------------*/
    static public function mdlMetodosPago()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT id, nombre, codigo, tipo, es_efectivo, permite_cambio
             FROM metodos_pago WHERE activo = 1 ORDER BY orden ASC, id ASC"
        );
        return $stmt->fetchAll() ?: [];
    }

    /*---------------------------------------------
    CLIENTE POR DEFECTO
    ---------------------------------------------*/
    static public function mdlClienteDefecto()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT id, nombre, tipo_documento, numero_documento
             FROM clientes WHERE estado = 1
             ORDER BY (nombre = 'CLIENTE VARIOS') DESC, id ASC LIMIT 1"
        );
        return $stmt->fetch() ?: null;
    }

    /*---------------------------------------------
    APERTURA DE CAJA ABIERTA
    ---------------------------------------------*/
    static public function mdlCajaAbierta()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT id, monto_inicial FROM caja_aperturas WHERE estado = 'ABIERTA' LIMIT 1"
        );
        return $stmt->fetch() ?: null;
    }

    /*---------------------------------------------
    REGISTRAR VENTA (transaccional)
    - Precios SIEMPRE desde la base de datos
    - Descuenta stock y escribe el kardex
    - Registra cada pago en caja
    - Genera ticket interno (serie T)
    ---------------------------------------------*/
    static public function mdlRegistrarVenta($datos)
    {
        $db = Conexion::conectar();

        try {
            $db->beginTransaction();

            /* --- 1. Caja abierta --- */
            $stmt = $db->prepare("SELECT id FROM caja_aperturas
                                  WHERE estado = 'ABIERTA' LIMIT 1 FOR UPDATE");
            $stmt->execute();
            $apertura = $stmt->fetch();

            if (!$apertura) {
                throw new Exception("Debes abrir la caja antes de registrar ventas.");
            }
            $idApertura = (int)$apertura["id"];

            /* --- 2. Productos bloqueados + precios de venta --- */
            $lineas = [];
            $totales = ["subtotal" => 0, "igv" => 0, "total" => 0];
            $preciosModificados = [];

            foreach ($datos["detalle"] as $linea) {
                $idProducto = (int)$linea["id_producto"];
                $cantidad = (float)$linea["cantidad"];

                $stmt = $db->prepare("SELECT id, codigo, nombre, unidad_medida, precio_venta, costo,
                                             stock, tipo_igv, estado
                                      FROM productos WHERE id = :id FOR UPDATE");
                $stmt->execute([":id" => $idProducto]);
                $producto = $stmt->fetch();

                if (!$producto) {
                    throw new Exception("Uno de los productos ya no existe.");
                }
                if ((int)$producto["estado"] !== 1) {
                    throw new Exception("El producto '" . $producto["nombre"] . "' esta inactivo.");
                }
                /* Se permite vender sin stock: el inventario puede quedar negativo
                   y se regulariza al registrar la compra correspondiente. */

                /* PRESENTACION (opcional): si la linea trae presentacion, el precio
                   de catalogo es el de la presentacion y el factor indica cuantas
                   unidades base descuenta del stock (1 millar = 1000 unid). */
                $idPresentacion = (int)($linea["id_presentacion"] ?? 0);
                $factor = 1.0;
                $nombrePresentacion = null;
                $unidadPresentacion = null;
                $precioCatalogo = round((float)$producto["precio_venta"], 2);

                if ($idPresentacion > 0) {
                    $stmtPres = $db->prepare(
                        "SELECT id, nombre, unidad_medida, factor, precio_venta
                         FROM producto_presentaciones
                         WHERE id = :id AND id_producto = :id_producto AND estado = 1
                         FOR UPDATE"
                    );
                    $stmtPres->execute([":id" => $idPresentacion, ":id_producto" => $idProducto]);
                    $presentacion = $stmtPres->fetch();

                    if (!$presentacion) {
                        throw new Exception("La presentacion seleccionada para '"
                            . $producto["nombre"] . "' ya no existe.");
                    }
                    $factor = (float)$presentacion["factor"];
                    if ($factor <= 0) {
                        throw new Exception("La presentacion '" . $presentacion["nombre"]
                            . "' tiene un factor invalido.");
                    }
                    $precioCatalogo = round((float)$presentacion["precio_venta"], 2);
                    $nombrePresentacion = $presentacion["nombre"];
                    $unidadPresentacion = $presentacion["unidad_medida"] ?: "NIU";
                }

                /* PRECIO: la base es SIEMPRE el precio del catalogo (de la
                   presentacion elegida o del producto). El precio enviado por el
                   navegador solo se acepta si el usuario tiene permiso para
                   modificarlo y el importe no queda por debajo del costo. */
                $precio = $precioCatalogo;
                $precioEnviado = round((float)($linea["precio"] ?? $precioCatalogo), 2);
                $precioModificado = false;

                if (abs($precioEnviado - $precioCatalogo) >= 0.005) {
                    if (empty($datos["permitir_precio_editado"])) {
                        throw new Exception("No tienes permisos para modificar el precio de '"
                            . $producto["nombre"] . "'.");
                    }

                    if (!empty($datos["precio_minimo_costo"])) {
                        /* El costo del producto es POR UNIDAD BASE; la presentacion
                           representa `factor` unidades, por eso se multiplica. */
                        $costoConIgv = round((float)$producto["costo"] * $factor * factorIgv(), 2);
                        if ($costoConIgv > 0 && $precioEnviado + 0.005 < $costoConIgv) {
                            throw new Exception("El precio de '" . $producto["nombre"]
                                . "' no puede ser menor que su costo (S/ "
                                . number_format($costoConIgv, 2, ".", "") . ").");
                        }
                    }

                    $precio = $precioEnviado;
                    $precioModificado = true;
                    $preciosModificados[] = [
                        "producto" => $producto["nombre"]
                            . ($nombrePresentacion ? " (" . $nombrePresentacion . ")" : ""),
                        "precio_catalogo" => $precioCatalogo,
                        "precio_vendido" => $precio,
                    ];
                }

                $descuento = round((float)$linea["descuento"], 2);
                $bruto = round($cantidad * $precio, 2);

                if ($descuento > $bruto) {
                    throw new Exception("El descuento supera el importe de '"
                        . $producto["nombre"] . "'.");
                }

                /* Desglose conforme al manual de NubeFact:
                   subtotal = valor_unitario * cantidad - descuento (sin IGV).
                   El total con IGV no se altera por el redondeo. */
                $calculo = desglosarLinea($cantidad, $precio, $descuento);

                $lineas[] = [
                    "id_producto" => $idProducto,
                    "producto_codigo" => $producto["codigo"],
                    "producto_nombre" => $producto["nombre"],
                    "unidad_medida" => $producto["unidad_medida"],
                    "id_presentacion" => $idPresentacion > 0 ? $idPresentacion : null,
                    "presentacion_nombre" => $nombrePresentacion,
                    "presentacion_unidad" => $unidadPresentacion,
                    "factor" => $factor,
                    "cantidad" => $cantidad,
                    "cantidad_base" => round($cantidad * $factor, 3),
                    "precio_unitario" => $calculo["precio_unitario"],
                    "valor_unitario" => $calculo["valor_unitario"],
                    "descuento" => $calculo["descuento"],
                    "subtotal" => $calculo["subtotal"],
                    "tipo_igv" => (int)$producto["tipo_igv"],
                    "igv" => $calculo["igv"],
                    "total" => $calculo["total"],
                ];

                $totales["subtotal"] = round($totales["subtotal"] + $calculo["subtotal"], 2);
                $totales["igv"] = round($totales["igv"] + $calculo["igv"], 2);
                $totales["total"] = round($totales["total"] + $calculo["total"], 2);
            }

            if (!$lineas) {
                throw new Exception("La venta no tiene productos.");
            }

            /* --- 3. Pagos --- */
            $totalVenta = $totales["total"];
            $sumaDigital = 0;
            $sumaEfectivo = 0;
            $pagosEfectivo = 0;
            $pagos = [];

            foreach ($datos["pagos"] as $pago) {
                $idMetodo = (int)$pago["id_metodo_pago"];
                $monto = round((float)$pago["monto"], 2);

                if ($monto <= 0) {
                    throw new Exception("Cada pago debe ser mayor a cero.");
                }

                $stmt = $db->prepare("SELECT id, nombre, es_efectivo, activo
                                      FROM metodos_pago WHERE id = :id FOR UPDATE");
                $stmt->execute([":id" => $idMetodo]);
                $metodo = $stmt->fetch();

                if (!$metodo || (int)$metodo["activo"] !== 1) {
                    throw new Exception("Metodo de pago no valido.");
                }

                if ((int)$metodo["es_efectivo"] === 1) {
                    $sumaEfectivo = round($sumaEfectivo + $monto, 2);
                    $pagosEfectivo++;
                } else {
                    $sumaDigital = round($sumaDigital + $monto, 2);
                }

                $pagos[] = [
                    "id_metodo_pago" => $idMetodo,
                    "monto" => $monto,
                    "es_efectivo" => (int)$metodo["es_efectivo"],
                    "referencia" => mb_substr(trim((string)($pago["referencia"] ?? "")), 0, 60),
                ];
            }

            if (!$pagos) {
                throw new Exception("Indica como se paga la venta.");
            }
            if ($sumaDigital > $totalVenta) {
                throw new Exception("Los pagos digitales superan el total de la venta.");
            }
            if (round($sumaEfectivo + $sumaDigital, 2) < $totalVenta) {
                throw new Exception("La suma de los pagos no cubre el total de la venta.");
            }

            $totalPagado = round($sumaDigital + $sumaEfectivo, 2);
            $vuelto = round($totalPagado - $totalVenta, 2);
            /* El vuelto se devuelve al cliente, por lo que SALE de la caja.
               Solo el efectivo realmente retenido permanece en el cajon. */
            $efectivoUsado = round(min($sumaEfectivo, $totalVenta - $sumaDigital), 2);

            /* --- 4. Numero de ticket (serie T) --- */
            $ticket = self::mdlReservarSerie($db, "TICKET");
            $codigo = $ticket["serie"] . "-" . str_pad($ticket["numero"], 6, "0", STR_PAD_LEFT);

            /* --- 5. Venta --- */
            $stmt = $db->prepare("INSERT INTO ventas
                    (codigo, id_cliente, id_usuario, id_caja, tipo_comprobante, fecha,
                     subtotal, igv, total, total_pagado, vuelto, estado, observacion)
                    VALUES
                    (:codigo, :id_cliente, :id_usuario, :id_caja, :tipo_comprobante, NOW(),
                     :subtotal, :igv, :total, :total_pagado, :vuelto, 'CONFIRMADA', :observacion)");
            $stmt->execute([
                ":codigo" => $codigo,
                ":id_cliente" => (int)$datos["id_cliente"],
                ":id_usuario" => (int)$datos["id_usuario"],
                ":id_caja" => $idApertura,
                ":tipo_comprobante" => $datos["tipo_comprobante"],
                ":subtotal" => $totales["subtotal"],
                ":igv" => $totales["igv"],
                ":total" => $totalVenta,
                ":total_pagado" => $totalPagado,
                ":vuelto" => $vuelto,
                ":observacion" => $datos["observacion"],
            ]);
            $idVenta = (int)$db->lastInsertId();

            /* --- 6. Detalle + kardex --- */
            $stmtDetalle = $db->prepare("INSERT INTO venta_detalle
                    (id_venta, id_producto, producto_codigo, producto_nombre, unidad_medida,
                     id_presentacion, presentacion_nombre, presentacion_unidad, factor,
                     cantidad, precio_unitario, valor_unitario, costo_unitario, descuento,
                     subtotal, tipo_igv, igv, total)
                    VALUES
                    (:id_venta, :id_producto, :producto_codigo, :producto_nombre, :unidad_medida,
                     :id_presentacion, :presentacion_nombre, :presentacion_unidad, :factor,
                     :cantidad, :precio_unitario, :valor_unitario, :costo_unitario, :descuento,
                     :subtotal, :tipo_igv, :igv, :total)");

            $stmtStock = $db->prepare("SELECT stock, costo FROM productos WHERE id = :id FOR UPDATE");
            $stmtUpdate = $db->prepare("UPDATE productos
                                        SET stock = :stock, fecha_actualizacion = :ahora
                                        WHERE id = :id");
            $stmtMov = $db->prepare("INSERT INTO movimientos
                    (id_producto, tipo, cantidad, costo_unitario, stock_anterior, stock_posterior,
                     costo_anterior, costo_posterior,
                     referencia_tipo, referencia_id, detalle, id_usuario, fecha)
                    VALUES
                    (:id_producto, 'SALIDA_VENTA', :cantidad, :costo_unitario, :stock_anterior, :stock_posterior,
                     :costo_anterior, :costo_posterior,
                     'VENTA', :referencia_id, :detalle, :id_usuario, NOW())");

            foreach ($lineas as $linea) {
                $stmtStock->execute([":id" => $linea["id_producto"]]);
                $filaStock = $stmtStock->fetch();
                $stock = (float)$filaStock["stock"];
                $costoProducto = round((float)$filaStock["costo"], 4);

                /* El stock se mueve en UNIDADES BASE: vender 2 millares
                   (factor 1000) descuenta 2000 unidades. */
                $nuevo = round($stock - $linea["cantidad_base"], 3);
                $stmtUpdate->execute([
                    ":stock" => $nuevo,
                    ":ahora" => date("Y-m-d H:i:s"),
                    ":id" => $linea["id_producto"],
                ]);

                $stmtDetalle->execute([
                    ":id_venta" => $idVenta,
                    ":id_producto" => $linea["id_producto"],
                    ":producto_codigo" => $linea["producto_codigo"],
                    ":producto_nombre" => $linea["producto_nombre"],
                    ":unidad_medida" => $linea["unidad_medida"],
                    ":id_presentacion" => $linea["id_presentacion"],
                    ":presentacion_nombre" => $linea["presentacion_nombre"],
                    ":presentacion_unidad" => $linea["presentacion_unidad"],
                    ":factor" => $linea["factor"],
                    ":cantidad" => $linea["cantidad"],
                    ":precio_unitario" => $linea["precio_unitario"],
                    ":valor_unitario" => $linea["valor_unitario"],
                    ":costo_unitario" => $costoProducto,
                    ":descuento" => $linea["descuento"],
                    ":subtotal" => $linea["subtotal"],
                    ":tipo_igv" => $linea["tipo_igv"],
                    ":igv" => $linea["igv"],
                    ":total" => $linea["total"],
                ]);

                $stmtMov->execute([
                    ":id_producto" => $linea["id_producto"],
                    ":cantidad" => -$linea["cantidad_base"],
                    ":costo_unitario" => $costoProducto,
                    ":stock_anterior" => $stock,
                    ":stock_posterior" => $nuevo,
                    ":costo_anterior" => $costoProducto,
                    ":costo_posterior" => $costoProducto,
                    ":referencia_id" => $idVenta,
                    ":detalle" => "Venta " . $codigo
                        . ($linea["presentacion_nombre"]
                            ? " - " . $linea["presentacion_nombre"] : ""),
                    ":id_usuario" => (int)$datos["id_usuario"],
                ]);
            }

            /* --- 7. Pagos en caja (uno por metodo) ---
               El movimiento de caja refleja el dinero que PERMANECE en el
               cajon: el efectivo retenido (el vuelto se devuelve al cliente
               y sale de la caja) y el importe integro de los pagos digitales,
               que nunca incrementan el efectivo fisico. */
            $stmtPago = $db->prepare("INSERT INTO venta_pagos
                    (id_venta, id_metodo_pago, monto, referencia, fecha)
                    VALUES (:id_venta, :id_metodo_pago, :monto, :referencia, NOW())");

            $stmtCaja = $db->prepare("INSERT INTO caja_movimientos
                    (id_apertura, tipo, monto, id_metodo_pago, es_efectivo,
                     descripcion, id_venta, id_usuario, fecha)
                    VALUES
                    (:id_apertura, 'VENTA', :monto, :id_metodo_pago, :es_efectivo,
                     :descripcion, :id_venta, :id_usuario, NOW())");

            $descripcionVenta = "Venta " . $codigo;
            if ($vuelto > 0) {
                $descripcionVenta .= " (vuelto S/ " . number_format($vuelto, 2, ".", "") . ")";
            }

            $repartido = 0.0;
            $indiceEfectivo = 0;

            foreach ($pagos as $pago) {
                $stmtPago->execute([
                    ":id_venta" => $idVenta,
                    ":id_metodo_pago" => $pago["id_metodo_pago"],
                    ":monto" => $pago["monto"],
                    ":referencia" => $pago["referencia"],
                ]);

                if ((int)$pago["es_efectivo"] === 1) {
                    $indiceEfectivo++;
                    if ($indiceEfectivo === $pagosEfectivo) {
                        /* Ultimo pago en efectivo: absorbe el redondeo */
                        $montoCaja = round($efectivoUsado - $repartido, 2);
                    } else {
                        $montoCaja = $sumaEfectivo > 0
                            ? round($efectivoUsado * ($pago["monto"] / $sumaEfectivo), 2)
                            : 0.0;
                        $repartido = round($repartido + $montoCaja, 2);
                    }
                } else {
                    $montoCaja = $pago["monto"];
                }

                if ($montoCaja == 0) {
                    /* El pago fue integramente devuelto: no deja saldo en caja. */
                    continue;
                }

                $stmtCaja->execute([
                    ":id_apertura" => $idApertura,
                    ":monto" => $montoCaja,
                    ":id_metodo_pago" => $pago["id_metodo_pago"],
                    ":es_efectivo" => (int)($pago["es_efectivo"] ?? 0),
                    ":descripcion" => $descripcionVenta,
                    ":id_venta" => $idVenta,
                    ":id_usuario" => (int)$datos["id_usuario"],
                ]);
            }

            /* --- 8. Ticket interno --- */
            $stmt = $db->prepare("INSERT INTO tickets
                    (id_venta, serie, numero, fecha_emision, id_usuario, impresiones)
                    VALUES (:id_venta, :serie, :numero, NOW(), :id_usuario, 0)");
            $stmt->execute([
                ":id_venta" => $idVenta,
                ":serie" => $ticket["serie"],
                ":numero" => $ticket["numero"],
                ":id_usuario" => (int)$datos["id_usuario"],
            ]);

            $db->commit();

            return [
                "ok" => true,
                "id" => $idVenta,
                "codigo" => $codigo,
                "totales" => $totales,
                "total_pagado" => $totalPagado,
                "vuelto" => $vuelto,
                "efectivo" => $efectivoUsado,
                "precios_modificados" => $preciosModificados,
            ];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $mensaje = $e->getMessage();
            if (strpos($mensaje, "SQLSTATE") !== false || strpos($mensaje, "Integrity") !== false) {
                error_log("POS mdlRegistrarVenta: " . $mensaje);
                $mensaje = "No se pudo registrar la venta (posible conflicto). Vuelve a intentarlo.";
            }
            return ["ok" => false, "msg" => $mensaje];
        }
    }

    /*---------------------------------------------
    ANULAR VENTA (solo con caja abierta)
    ---------------------------------------------*/
    static public function mdlAnularVenta($id, $motivo, $idUsuario)
    {
        $db = Conexion::conectar();

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT id, codigo, estado, id_caja
                                  FROM ventas WHERE id = :id FOR UPDATE");
            $stmt->execute([":id" => (int)$id]);
            $venta = $stmt->fetch();

            if (!$venta) {
                throw new Exception("La venta indicada no existe.");
            }
            if ($venta["estado"] === "ANULADA") {
                throw new Exception("La venta ya fue anulada.");
            }
            if ($venta["estado"] !== "CONFIRMADA") {
                throw new Exception("La venta no puede anularse en su estado actual.");
            }

            /* La caja de la venta debe seguir abierta para reversar sus movimientos */
            if ($venta["id_caja"] !== null) {
                $stmt = $db->prepare("SELECT id FROM caja_aperturas
                                      WHERE id = :id AND estado = 'ABIERTA' FOR UPDATE");
                $stmt->execute([":id" => (int)$venta["id_caja"]]);
                if (!$stmt->fetch()) {
                    throw new Exception("No se puede anular: la caja de esa venta ya fue cerrada. "
                        . "Gestiona la diferencia desde el arqueo de caja.");
                }
            }

            /* Si la venta tiene comprobante electronico, la anulacion debe
               registrarse tambien en SUNAT (comunicacion de baja) antes de
               anular la venta, de lo contrario quedaria un comprobante
               emitido de una venta anulada. */
            $stmt = $db->prepare("SELECT estado, serie, numero
                                  FROM comprobantes_electronicos
                                  WHERE id_venta = :id LIMIT 1 FOR UPDATE");
            $stmt->execute([":id" => (int)$id]);
            $comprobante = $stmt->fetch();

            if ($comprobante && $comprobante["estado"] !== "ANULADA") {
                throw new Exception("La venta " . $venta["codigo"] . " tiene el comprobante "
                    . $comprobante["serie"] . "-" . (int)$comprobante["numero"] . " en estado "
                    . $comprobante["estado"] . ". Anula primero el comprobante en el modulo "
                    . "Comprobantes para que se comunique la baja a SUNAT.");
            }

            /* Revertir stock y kardex (en unidades base: cantidad x factor) */
            $stmt = $db->prepare("SELECT id_producto, producto_nombre, cantidad, costo_unitario,
                                         COALESCE(factor, 1) AS factor
                                  FROM venta_detalle WHERE id_venta = :id");
            $stmt->execute([":id" => (int)$id]);
            $lineas = $stmt->fetchAll() ?: [];

            foreach ($lineas as $linea) {
                if (!$linea["id_producto"]) {
                    continue;
                }

                $factorLinea = (float)$linea["factor"];
                if ($factorLinea <= 0) {
                    $factorLinea = 1.0;
                }
                $cantidadBase = round((float)$linea["cantidad"] * $factorLinea, 3);

                $stmtStock = $db->prepare("SELECT stock, costo FROM productos WHERE id = :id FOR UPDATE");
                $stmtStock->execute([":id" => (int)$linea["id_producto"]]);
                $filaStock = $stmtStock->fetch();
                $stock = (float)$filaStock["stock"];
                $costoActual = round((float)$filaStock["costo"], 4);

                $nuevo = round($stock + $cantidadBase, 3);

                /* La mercaderia devuelta entra a su costo de origen: se
                   recalcula el promedio ponderado del producto. */
                $costoDevuelto = round((float)$linea["costo_unitario"], 4);
                $costoNuevo = $costoActual;
                if ($nuevo > 0) {
                    $costoNuevo = round((($stock * $costoActual)
                        + ($cantidadBase * $costoDevuelto)) / $nuevo, 4);
                }

                $db->prepare("UPDATE productos
                              SET stock = :stock, costo = :costo, fecha_actualizacion = :ahora
                              WHERE id = :id")
                   ->execute([
                       ":stock" => $nuevo,
                       ":costo" => $costoNuevo,
                       ":ahora" => date("Y-m-d H:i:s"),
                       ":id" => (int)$linea["id_producto"],
                   ]);

                $db->prepare("INSERT INTO movimientos
                        (id_producto, tipo, cantidad, costo_unitario, stock_anterior, stock_posterior,
                         costo_anterior, costo_posterior,
                         referencia_tipo, referencia_id, detalle, id_usuario, fecha)
                        VALUES
                        (:id_producto, 'ANULACION_VENTA', :cantidad, :costo_unitario, :stock_anterior, :stock_posterior,
                         :costo_anterior, :costo_posterior,
                         'VENTA', :referencia_id, :detalle, :id_usuario, NOW())")
                   ->execute([
                       ":id_producto" => (int)$linea["id_producto"],
                       ":cantidad" => $cantidadBase,
                       ":costo_unitario" => $costoDevuelto,
                       ":stock_anterior" => $stock,
                       ":stock_posterior" => $nuevo,
                       ":costo_anterior" => $costoActual,
                       ":costo_posterior" => $costoNuevo,
                       ":referencia_id" => (int)$id,
                       ":detalle" => "Anulacion de venta " . $venta["codigo"]
                           . ($motivo !== "" ? " - " . $motivo : ""),
                       ":id_usuario" => (int)$idUsuario,
                   ]);
            }

            /* Quitar los movimientos de caja de esta venta */
            $db->prepare("DELETE FROM caja_movimientos WHERE id_venta = :id")
               ->execute([":id" => (int)$id]);

            $db->prepare("UPDATE ventas SET estado = 'ANULADA', observacion = :obs
                          WHERE id = :id AND estado = 'CONFIRMADA'")
               ->execute([
                   ":obs" => "ANULADA: " . $motivo,
                   ":id" => (int)$id,
               ]);

            $db->commit();
            return ["ok" => true, "codigo" => $venta["codigo"]];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $mensaje = $e->getMessage();
            if (strpos($mensaje, "SQLSTATE") !== false) {
                error_log("POS mdlAnularVenta: " . $mensaje);
                $mensaje = "No se pudo anular la venta.";
            }
            return ["ok" => false, "msg" => $mensaje];
        }
    }

    /*---------------------------------------------
    LISTADO DE VENTAS
    ---------------------------------------------*/
    static public function mdlListarVentas($filtros = [])
    {
        $db = Conexion::conectar();

        $where = ["1 = 1"];
        $params = [];

        $busqueda = trim((string)($filtros["busqueda"] ?? ""));
        if ($busqueda !== "") {
            $where[] = "(v.codigo LIKE :b1 OR c.nombre LIKE :b2 OR u.nombre LIKE :b3)";
            $params[":b1"] = "%" . $busqueda . "%";
            $params[":b2"] = "%" . $busqueda . "%";
            $params[":b3"] = "%" . $busqueda . "%";
        }

        $estado = strtoupper(trim((string)($filtros["estado"] ?? "")));
        if (in_array($estado, self::ESTADOS, true)) {
            $where[] = "v.estado = :estado";
            $params[":estado"] = $estado;
        }

        $tipoComprobante = strtoupper(trim((string)($filtros["tipo_comprobante"] ?? "")));
        if (in_array($tipoComprobante, ["NOTA", "BOLETA", "FACTURA"], true)) {
            $where[] = "v.tipo_comprobante = :tipo_comprobante";
            $params[":tipo_comprobante"] = $tipoComprobante;
        }

        if (!empty($filtros["fecha_desde"])) {
            $where[] = "v.fecha >= :fecha_desde";
            $params[":fecha_desde"] = $filtros["fecha_desde"] . " 00:00:00";
        }
        if (!empty($filtros["fecha_hasta"])) {
            $where[] = "v.fecha <= :fecha_hasta";
            $params[":fecha_hasta"] = $filtros["fecha_hasta"] . " 23:59:59";
        }

        $sqlWhere = implode(" AND ", $where);

        $stmt = $db->prepare("SELECT COUNT(*) FROM ventas v
                              JOIN clientes c ON c.id = v.id_cliente
                              JOIN usuarios u ON u.id = v.id_usuario
                              WHERE " . $sqlWhere);
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        $porPagina = max(1, min(100, (int)($filtros["porPagina"] ?? 15)));
        $paginas = max(1, (int)ceil($total / $porPagina));
        $pagina = max(1, min($paginas, (int)($filtros["pagina"] ?? 1)));
        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare("SELECT v.id, v.codigo, v.fecha, v.tipo_comprobante,
                                     ce.serie AS comprobante_serie, ce.numero AS comprobante_numero,
                                     ce.estado AS comprobante_estado,
                                     v.subtotal, v.igv, v.total,
                                     v.total_pagado, v.vuelto, v.estado, v.observacion,
                                     c.nombre AS cliente, u.nombre AS usuario,
                                     (SELECT COUNT(*) FROM venta_detalle d WHERE d.id_venta = v.id) AS items,
                                     (SELECT GROUP_CONCAT(mp.nombre SEPARATOR ', ')
                                        FROM venta_pagos vp
                                        JOIN metodos_pago mp ON mp.id = vp.id_metodo_pago
                                        WHERE vp.id_venta = v.id) AS metodos
                              FROM ventas v
                              JOIN clientes c ON c.id = v.id_cliente
                              JOIN usuarios u ON u.id = v.id_usuario
                              LEFT JOIN comprobantes_electronicos ce ON ce.id_venta = v.id
                              WHERE " . $sqlWhere . "
                              ORDER BY v.id DESC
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
    OBTENER VENTA COMPLETA
    ---------------------------------------------*/
    static public function mdlObtenerVenta($id)
    {
        $db = Conexion::conectar();

        $stmt = $db->prepare("SELECT v.*, c.nombre AS cliente, c.tipo_documento AS cliente_tipo_doc,
                                     c.numero_documento AS cliente_documento,
                                     c.direccion AS cliente_direccion,
                                     u.nombre AS usuario
                              FROM ventas v
                              JOIN clientes c ON c.id = v.id_cliente
                              JOIN usuarios u ON u.id = v.id_usuario
                              WHERE v.id = :id");
        $stmt->execute([":id" => (int)$id]);
        $venta = $stmt->fetch();

        if (!$venta) {
            return null;
        }

        $stmt = $db->prepare("SELECT vd.*, p.codigo_producto_sunat
                              FROM venta_detalle vd
                              LEFT JOIN productos p ON p.id = vd.id_producto
                              WHERE vd.id_venta = :id ORDER BY vd.id ASC");
        $stmt->execute([":id" => (int)$id]);
        $venta["detalle"] = $stmt->fetchAll() ?: [];

        $stmt = $db->prepare("SELECT vp.monto, vp.referencia, vp.fecha, mp.nombre AS metodo,
                                     mp.es_efectivo
                              FROM venta_pagos vp
                              JOIN metodos_pago mp ON mp.id = vp.id_metodo_pago
                              WHERE vp.id_venta = :id ORDER BY vp.id ASC");
        $stmt->execute([":id" => (int)$id]);
        $venta["pagos"] = $stmt->fetchAll() ?: [];

        $stmt = $db->prepare("SELECT serie, numero, impresiones, ultima_impresion
                              FROM tickets WHERE id_venta = :id");
        $stmt->execute([":id" => (int)$id]);
        $venta["ticket"] = $stmt->fetch() ?: null;

        return $venta;
    }

    static public function mdlAsegurarTokenCompartirTicket($idVenta)
    {
        $db = Conexion::conectar();
        $stmt = $db->prepare("SELECT token_compartir FROM tickets WHERE id_venta = :id LIMIT 1");
        $stmt->execute([":id" => (int)$idVenta]);
        $token = $stmt->fetchColumn();

        if ($token !== false && $token !== null && $token !== "") {
            return (string)$token;
        }

        $nuevoToken = bin2hex(random_bytes(32));
        $stmt = $db->prepare(
            "UPDATE tickets SET token_compartir = :token
             WHERE id_venta = :id AND token_compartir IS NULL"
        );
        $stmt->execute([":token" => $nuevoToken, ":id" => (int)$idVenta]);

        $stmt = $db->prepare("SELECT token_compartir FROM tickets WHERE id_venta = :id LIMIT 1");
        $stmt->execute([":id" => (int)$idVenta]);
        $token = $stmt->fetchColumn();

        return ($token !== false && $token !== null && $token !== "") ? (string)$token : null;
    }

    static public function mdlValidarTokenCompartirTicket($idVenta, $token)
    {
        if ((int)$idVenta <= 0 || !preg_match('/^[a-f0-9]{64}$/i', (string)$token)) {
            return false;
        }

        $stmt = Conexion::conectar()->prepare(
            "SELECT 1 FROM tickets
             WHERE id_venta = :id AND token_compartir = :token LIMIT 1"
        );
        $stmt->execute([":id" => (int)$idVenta, ":token" => (string)$token]);

        return (bool)$stmt->fetchColumn();
    }

    /*---------------------------------------------
    REGISTRO DE IMPRESION DEL TICKET INTERNO
    Mantiene el historial de impresiones exigido por
    el manual (el ticket no es un comprobante tributario,
    pero si debe registrar cuantas veces se reimprimio).
    ---------------------------------------------*/
    static public function mdlRegistrarImpresion($idVenta)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE tickets SET impresiones = impresiones + 1, ultima_impresion = NOW()
             WHERE id_venta = :id"
        );
        $stmt->bindValue(":id", (int)$idVenta, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }

    /*---------------------------------------------
    RESUMEN PARA EL POS
    ---------------------------------------------*/
    static public function mdlResumen()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT COUNT(*) AS ventas,
                    COALESCE(SUM(CASE WHEN estado = 'CONFIRMADA' THEN total ELSE 0 END), 0) AS monto,
                    COALESCE(SUM(CASE WHEN estado = 'ANULADA' THEN 1 ELSE 0 END), 0) AS anuladas
             FROM ventas"
        );
        return $stmt->fetch() ?: [];
    }

    /*---------------------------------------------
    RESERVA DE SERIE DENTRO DE LA TRANSACCION
    ---------------------------------------------*/
    private static function mdlReservarSerie($db, $tipo)
    {
        $stmt = $db->prepare("SELECT id, serie, ultimo_numero FROM series
                              WHERE tipo = :tipo ORDER BY id ASC LIMIT 1 FOR UPDATE");
        $stmt->execute([":tipo" => $tipo]);
        $serie = $stmt->fetch();

        if (!$serie) {
            throw new Exception("No existe una serie configurada para " . $tipo . ".");
        }

        $numero = (int)$serie["ultimo_numero"] + 1;

        $db->prepare("UPDATE series SET ultimo_numero = :numero WHERE id = :id")
           ->execute([":numero" => $numero, ":id" => (int)$serie["id"]]);

        return ["serie" => $serie["serie"], "numero" => $numero];
    }
}
