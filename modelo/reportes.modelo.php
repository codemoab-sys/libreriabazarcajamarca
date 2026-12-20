<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
MODELO DE REPORTES
Consultas de solo lectura con parametros por fecha.
=============================================*/

class ModeloReportes
{
    /*---------------------------------------------
    UTILIDADES
    ---------------------------------------------*/

    /* Rango [desde, hasta] valido, con intercambio si viene invertido */
    static public function mdlRango($filtros)
    {
        $desde = soloFecha($filtros["fecha_desde"] ?? "", date("Y-m-01"));
        $hasta = soloFecha($filtros["fecha_hasta"] ?? "", date("Y-m-d"));
        if ($desde > $hasta) {
            $tmp = $desde;
            $desde = $hasta;
            $hasta = $tmp;
        }
        return [$desde, $hasta];
    }

    static private function mdlCondFechaHora($param, $campo, &$params, $desde, $hasta)
    {
        $params[":" . $param . "Desde"] = $desde . " 00:00:00";
        $params[":" . $param . "Hasta"] = $hasta . " 23:59:59";
        return $campo . " >= :" . $param . "Desde AND " . $campo . " <= :" . $param . "Hasta";
    }

    static private function mdlCondFecha($param, $campo, &$params, $desde, $hasta)
    {
        $params[":" . $param . "Desde"] = $desde;
        $params[":" . $param . "Hasta"] = $hasta;
        return $campo . " >= :" . $param . "Desde AND " . $campo . " <= :" . $param . "Hasta";
    }

    static private function mdlId($clave, $filtros)
    {
        $valor = (int)($filtros[$clave] ?? 0);
        return $valor > 0 ? $valor : null;
    }

    static private function mdlEjecutar($sql, $params)
    {
        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;
        return $filas;
    }

    /*---------------------------------------------
    VENTAS
    ---------------------------------------------*/

    static public function mdlResumenVentas($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFechaHora("v", "v.fecha", $params, $desde, $hasta);
        if (self::mdlId("id_usuario", $filtros)) {
            $condicion .= " AND v.id_usuario = :idUsuario";
            $params[":idUsuario"] = self::mdlId("id_usuario", $filtros);
        }

        $sql = "SELECT COUNT(*) ventas,
                       COALESCE(SUM(CASE WHEN v.estado = 'CONFIRMADA' THEN v.total END), 0) total,
                       COALESCE(SUM(CASE WHEN v.estado = 'CONFIRMADA' THEN v.igv END), 0) igv,
                       COALESCE(SUM(CASE WHEN v.estado = 'CONFIRMADA' THEN v.total_pagado END), 0) pagado,
                       SUM(v.estado = 'ANULADA') anuladas
                FROM ventas v
                WHERE " . $condicion;
        $resumen = self::mdlEjecutar($sql, $params)[0] ?? [];

        /* El costo se toma del costo unitario registrado en la linea de venta
           (costo promedio ponderado SIN IGV en el momento de la venta). */
        $sqlUtilidad = "SELECT COALESCE(SUM(vd.cantidad * vd.costo_unitario), 0) costo
                        FROM venta_detalle vd
                        JOIN ventas v ON v.id = vd.id_venta
                        WHERE v.estado = 'CONFIRMADA' AND " . $condicion;
        $costo = self::mdlEjecutar($sqlUtilidad, $params)[0]["costo"] ?? 0;

        $total = (float)$resumen["total"];
        $ventas = (int)$resumen["ventas"];

        return [
            "ventas" => $ventas,
            "anuladas" => (int)$resumen["anuladas"],
            "total" => money($total),
            "igv" => money($resumen["igv"]),
            "pagado" => money($resumen["pagado"]),
            "ticket_promedio" => money($ventas > 0 ? $total / $ventas : 0),
            "costo" => money($costo),
            "utilidad" => money($total - (float)$costo),
            "desde" => $desde,
            "hasta" => $hasta,
        ];
    }

    static public function mdlVentasPorFecha($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFechaHora("v", "v.fecha", $params, $desde, $hasta);
        if (self::mdlId("id_usuario", $filtros)) {
            $condicion .= " AND v.id_usuario = :idUsuario";
            $params[":idUsuario"] = self::mdlId("id_usuario", $filtros);
        }

        $sql = "SELECT DATE(v.fecha) fecha,
                       COUNT(*) cantidad,
                       COALESCE(SUM(v.total), 0) total,
                       COALESCE(SUM(v.igv), 0) igv
                FROM ventas v
                WHERE v.estado = 'CONFIRMADA' AND " . $condicion . "
                GROUP BY DATE(v.fecha)
                ORDER BY fecha DESC";
        return self::mdlEjecutar($sql, $params);
    }

    static public function mdlVentasPorProducto($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFechaHora("v", "v.fecha", $params, $desde, $hasta);
        if (self::mdlId("id_usuario", $filtros)) {
            $condicion .= " AND v.id_usuario = :idUsuario";
            $params[":idUsuario"] = self::mdlId("id_usuario", $filtros);
        }

        $sql = "SELECT p.codigo codigo, p.nombre producto,
                       COALESCE(SUM(vd.cantidad), 0) cantidad,
                       COALESCE(SUM(vd.total), 0) total,
                       COALESCE(SUM(vd.cantidad * vd.costo_unitario), 0) costo,
                       COALESCE(SUM(vd.total - vd.cantidad * vd.costo_unitario), 0) utilidad
                FROM venta_detalle vd
                JOIN ventas v ON v.id = vd.id_venta
                JOIN productos p ON p.id = vd.id_producto
                WHERE v.estado = 'CONFIRMADA' AND " . $condicion . "
                GROUP BY p.id
                ORDER BY total DESC
                LIMIT 300";
        return self::mdlEjecutar($sql, $params);
    }

    static public function mdlVentasPorUsuario($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFechaHora("v", "v.fecha", $params, $desde, $hasta);

        $sql = "SELECT u.nombre usuario, u.usuario cuenta,
                       COUNT(*) cantidad,
                       COALESCE(SUM(v.total), 0) total,
                       COALESCE(SUM(v.igv), 0) igv
                FROM ventas v
                JOIN usuarios u ON u.id = v.id_usuario
                WHERE v.estado = 'CONFIRMADA' AND " . $condicion . "
                GROUP BY u.id
                ORDER BY total DESC";
        return self::mdlEjecutar($sql, $params);
    }

    static public function mdlVentasPorMetodo($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFechaHora("v", "v.fecha", $params, $desde, $hasta);

        $sql = "SELECT mp.nombre metodo, mp.es_efectivo,
                       COUNT(*) operaciones,
                       COALESCE(SUM(vp.monto), 0) monto
                FROM venta_pagos vp
                JOIN ventas v ON v.id = vp.id_venta
                JOIN metodos_pago mp ON mp.id = vp.id_metodo_pago
                WHERE v.estado = 'CONFIRMADA' AND " . $condicion . "
                GROUP BY mp.id
                ORDER BY monto DESC";
        return self::mdlEjecutar($sql, $params);
    }

    /*---------------------------------------------
    COMPRAS
    ---------------------------------------------*/

    static public function mdlComprasPorFecha($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("c", "c.fecha", $params, $desde, $hasta);
        if (self::mdlId("id_proveedor", $filtros)) {
            $condicion .= " AND c.id_proveedor = :idProveedor";
            $params[":idProveedor"] = self::mdlId("id_proveedor", $filtros);
        }

        $sql = "SELECT c.fecha,
                       COUNT(*) compras,
                       COALESCE(SUM(c.subtotal), 0) subtotal,
                       COALESCE(SUM(c.igv), 0) igv,
                       COALESCE(SUM(c.total), 0) total
                FROM compras c
                WHERE c.estado = 'REGISTRADA' AND " . $condicion . "
                GROUP BY c.fecha
                ORDER BY c.fecha DESC";
        return self::mdlEjecutar($sql, $params);
    }

    static public function mdlComprasPorProveedor($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("c", "c.fecha", $params, $desde, $hasta);
        if (self::mdlId("id_proveedor", $filtros)) {
            $condicion .= " AND c.id_proveedor = :idProveedor";
            $params[":idProveedor"] = self::mdlId("id_proveedor", $filtros);
        }

        $sql = "SELECT COALESCE(NULLIF(p.nombre_comercial, ''), p.razon_social) proveedor,
                       p.numero_documento documento,
                       COUNT(*) compras,
                       COALESCE(SUM(c.total), 0) total
                FROM compras c
                JOIN proveedores p ON p.id = c.id_proveedor
                WHERE c.estado = 'REGISTRADA' AND " . $condicion . "
                GROUP BY p.id
                ORDER BY total DESC";
        return self::mdlEjecutar($sql, $params);
    }

    /*---------------------------------------------
    CAJA
    ---------------------------------------------*/

    static public function mdlAperturas($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("ca", "DATE(ca.fecha_apertura)", $params, $desde, $hasta);
        if (self::mdlId("id_usuario", $filtros)) {
            $condicion .= " AND ca.id_usuario = :idUsuario";
            $params[":idUsuario"] = self::mdlId("id_usuario", $filtros);
        }

        $sql = "SELECT ca.fecha_apertura, ca.estado,
                       ua.nombre usuario,
                       ca.monto_inicial, ca.monto_esperado, ca.monto_contado, ca.diferencia,
                       uc.nombre usuario_cierre, ca.fecha_cierre, ca.observaciones
                FROM caja_aperturas ca
                JOIN usuarios ua ON ua.id = ca.id_usuario
                LEFT JOIN usuarios uc ON uc.id = ca.id_usuario_cierre
                WHERE " . $condicion . "
                ORDER BY ca.fecha_apertura DESC
                LIMIT 500";
        return self::mdlEjecutar($sql, $params);
    }

    static public function mdlMovimientosCaja($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("cm", "DATE(cm.fecha)", $params, $desde, $hasta);

        $sql = "SELECT DATE(cm.fecha) fecha, cm.tipo,
                       COALESCE(mp.nombre, 'Efectivo') metodo,
                       COUNT(*) operaciones,
                       COALESCE(SUM(cm.monto), 0) monto
                FROM caja_movimientos cm
                LEFT JOIN metodos_pago mp ON mp.id = cm.id_metodo_pago
                WHERE cm.tipo IN ('INGRESO', 'EGRESO') AND " . $condicion . "
                GROUP BY DATE(cm.fecha), cm.tipo, mp.nombre
                ORDER BY fecha DESC, cm.tipo
                LIMIT 500";
        return self::mdlEjecutar($sql, $params);
    }

    /*---------------------------------------------
    COMPROBANTES ELECTRONICOS
    ---------------------------------------------*/

    static public function mdlComprobantes($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("ce", "ce.fecha_emision", $params, $desde, $hasta);

        $sql = "SELECT ce.serie, ce.tipo_de_comprobante, ce.estado,
                       COUNT(*) cantidad,
                       COALESCE(SUM(ce.total), 0) total,
                       SUM(CASE WHEN ce.estado = 'RECHAZADA' THEN 1 ELSE 0 END) rechazados
                FROM comprobantes_electronicos ce
                WHERE " . $condicion . "
                GROUP BY ce.serie, ce.tipo_de_comprobante, ce.estado
                ORDER BY ce.serie, ce.estado";
        return self::mdlEjecutar($sql, $params);
    }

    static public function mdlTickets($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("v", "v.fecha", $params, $desde, $hasta);

        $sql = "SELECT t.serie, t.numero, v.codigo, v.fecha, cl.nombre cliente,
                       v.total, v.estado, t.impresiones
                FROM tickets t
                JOIN ventas v ON v.id = t.id_venta
                LEFT JOIN clientes cl ON cl.id = v.id_cliente
                WHERE " . $condicion . "
                ORDER BY t.id DESC
                LIMIT 300";
        return self::mdlEjecutar($sql, $params);
    }

    /*---------------------------------------------
    COMPROBANTES PENDIENTES DE VERIFICACION

    Documentos cuya emision no pudo confirmarse: el estado real
    en NubeFact es desconocido y hay que verificarlo antes de
    reemitir (nunca se reenvian a ciegas).
    ---------------------------------------------*/
    static public function mdlComprobantesPendientes($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("ce", "ce.fecha_emision", $params, $desde, $hasta);

        $sql = "SELECT ce.serie, ce.numero, ce.tipo_de_comprobante, ce.estado,
                       ce.cliente_denominacion, ce.total, ce.fecha_emision,
                       ce.intentos, ce.ultimo_intento, v.codigo venta
                FROM comprobantes_electronicos ce
                JOIN ventas v ON v.id = ce.id_venta
                WHERE ce.estado IN ('ENVIANDO','ERROR','SIN_RESPUESTA','PENDIENTE')
                  AND " . $condicion . "
                ORDER BY ce.id DESC
                LIMIT 300";
        return self::mdlEjecutar($sql, $params);
    }

    /*---------------------------------------------
    COMPROBANTES RECHAZADOS O CON ERRORES
    ---------------------------------------------*/
    static public function mdlComprobantesRechazados($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("ce", "ce.fecha_emision", $params, $desde, $hasta);

        $sql = "SELECT ce.serie, ce.numero, ce.tipo_de_comprobante, ce.estado,
                       ce.cliente_denominacion, ce.total, ce.fecha_emision,
                       ce.sunat_responsecode, ce.sunat_description, ce.sunat_soap_error,
                       v.codigo venta
                FROM comprobantes_electronicos ce
                JOIN ventas v ON v.id = ce.id_venta
                WHERE ce.estado = 'RECHAZADA'
                  AND " . $condicion . "
                ORDER BY ce.id DESC
                LIMIT 300";
        return self::mdlEjecutar($sql, $params);
    }

    /*---------------------------------------------
    INVENTARIO
    ---------------------------------------------*/

    static public function mdlBajoStock()
    {
        $sql = "SELECT p.codigo, p.nombre, p.stock, p.stock_minimo, p.precio_venta,
                       COALESCE(c.nombre, 'Sin categoria') categoria
                FROM productos p
                LEFT JOIN categorias c ON c.id = p.id_categoria
                WHERE p.estado = 1 AND p.stock <= p.stock_minimo
                ORDER BY (p.stock - p.stock_minimo) ASC, p.nombre
                LIMIT 300";
        return self::mdlEjecutar($sql, []);
    }

    /* Productos con stock negativo: unidades vendidas que deben reponer
       (se regularizan al registrar la compra correspondiente). */
    static public function mdlStockNegativo()
    {
        $sql = "SELECT p.codigo, p.nombre, p.stock, p.stock_minimo, p.precio_venta,
                       COALESCE(c.nombre, 'Sin categoria') categoria
                FROM productos p
                LEFT JOIN categorias c ON c.id = p.id_categoria
                WHERE p.estado = 1 AND p.stock < 0
                ORDER BY p.stock ASC, p.nombre
                LIMIT 300";
        return self::mdlEjecutar($sql, []);
    }

    /*---------------------------------------------
    COMPRAS (cuentas por pagar y analisis)
    ---------------------------------------------*/

    static public function mdlComprasPorProducto($filtros)
    {
        [$desde, $hasta] = self::mdlRango($filtros);
        $params = [];
        $condicion = self::mdlCondFecha("c", "c.fecha", $params, $desde, $hasta);

        /* unidades en base: cantidad x factor (presentacion -> unidades) */
        $sql = "SELECT COALESCE(pr.codigo, '') AS codigo,
                       cd.producto_nombre AS producto,
                       SUM(cd.cantidad * COALESCE(cd.factor, 1)) AS unidades,
                       SUM(cd.subtotal) AS monto
                FROM compra_detalle cd
                JOIN compras c ON c.id = cd.id_compra
                LEFT JOIN productos pr ON pr.id = cd.id_producto
                WHERE c.estado = 'REGISTRADA' AND " . $condicion . "
                GROUP BY cd.id_producto, cd.producto_nombre, pr.codigo
                ORDER BY monto DESC
                LIMIT 500";
        return self::mdlEjecutar($sql, $params);
    }

    /* Saldo pendiente actual a proveedores (solo credito registrado) */
    static public function mdlCuentasPorPagar()
    {
        $sql = "SELECT p.razon_social AS proveedor,
                       COUNT(*) AS compras,
                       GREATEST(SUM(c.total) - COALESCE(
                           SUM((SELECT SUM(cp.monto) FROM compra_pagos cp
                                WHERE cp.id_compra = c.id)), 0), 0) AS saldo
                FROM compras c
                JOIN proveedores p ON p.id = c.id_proveedor
                WHERE c.estado = 'REGISTRADA' AND c.forma_pago = 'CREDITO'
                GROUP BY p.id, p.razon_social
                HAVING saldo > 0
                ORDER BY saldo DESC
                LIMIT 300";
        return self::mdlEjecutar($sql, []);
    }

    static public function mdlInventarioActual()
    {
        $sql = "SELECT p.codigo, p.nombre, COALESCE(c.nombre, 'Sin categoria') categoria,
                       p.precio_compra, p.costo, p.precio_venta, p.stock, p.stock_minimo,
                       (p.stock * p.costo) valor_compra,
                       (p.stock * p.precio_venta) valor_venta
                FROM productos p
                LEFT JOIN categorias c ON c.id = p.id_categoria
                WHERE p.estado = 1
                ORDER BY p.nombre
                LIMIT 500";
        return self::mdlEjecutar($sql, []);
    }
}
