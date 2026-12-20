<?php

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/util.php";

/*=============================================
CATALOGO DE PRODUCTOS - LIBRERIA
=============================================*/

class ModeloProductos
{
    /*=============================================
    LISTADO CON BUSQUEDA, FILTROS Y PAGINACION
    $filtros = [busqueda, categoria, estado, orden, pagina, porPagina]
    =============================================*/
    static public function mdlListar($filtros = [])
    {
        $db = Conexion::conectar();

        $busqueda = trim($filtros["busqueda"] ?? "");
        $categoria = (int)($filtros["categoria"] ?? 0);
        $estado = $filtros["estado"] ?? "";
        $orden = $filtros["orden"] ?? "nombre";
        $pagina = max(1, (int)($filtros["pagina"] ?? 1));
        $porPagina = min(100, max(1, (int)($filtros["porPagina"] ?? 25)));

        $ordenPermitido = [
            "nombre" => "p.nombre ASC",
            "nombre_desc" => "p.nombre DESC",
            "codigo" => "p.codigo ASC",
            "stock" => "p.stock ASC",
            "stock_desc" => "p.stock DESC",
            "precio" => "p.precio_venta ASC",
            "precio_desc" => "p.precio_venta DESC",
            "reciente" => "p.fecha_alta DESC",
        ];
        $ordenSql = $ordenPermitido[$orden] ?? $ordenPermitido["nombre"];

        $where = [];
        $params = [];

        if ($busqueda !== "") {
            $where[] = "(p.nombre LIKE :busqueda OR p.codigo LIKE :busqueda OR p.codigo_barras LIKE :busqueda OR p.marca LIKE :busqueda)";
            $params[":busqueda"] = "%" . $busqueda . "%";
        }
        if ($categoria > 0) {
            $where[] = "p.id_categoria = :categoria";
            $params[":categoria"] = $categoria;
        }
        if ($estado !== "" && $estado !== null) {
            $where[] = "p.estado = :estado";
            $params[":estado"] = (int)$estado;
        }

        $sqlWhere = $where ? " WHERE " . implode(" AND ", $where) : "";

        $stmt = $db->prepare(
            "SELECT COUNT(*) AS total FROM productos p" . $sqlWhere
        );
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)["total"];
        $stmt = null;

        $desde = ($pagina - 1) * $porPagina;

        $stmt = $db->prepare(
            "SELECT p.*, c.nombre AS categoria
             FROM productos p
             LEFT JOIN categorias c ON c.id = p.id_categoria"
            . $sqlWhere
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

    /*=============================================
    UN PRODUCTO POR ID
    =============================================*/
    static public function mdlObtener($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT p.*, c.nombre AS categoria
             FROM productos p
             LEFT JOIN categorias c ON c.id = p.id_categoria
             WHERE p.id = :id"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtenerPorCodigo($codigo)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT * FROM productos WHERE codigo = :codigo OR codigo_barras = :codigo LIMIT 1"
        );
        $stmt->bindParam(":codigo", $codigo, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /*=============================================
    BUSQUEDA PARA EL POS (activos, con stock)
    =============================================*/
    static public function mdlBuscarPOS($busqueda, $limite = 30)
    {
        $busqueda = trim((string)$busqueda);
        $limite = min(100, max(1, (int)$limite));

        $sql = "SELECT p.id, p.codigo, p.codigo_barras, p.nombre, p.marca, p.unidad_medida,
                       p.precio_venta, p.stock, p.tipo_igv, p.imagen, c.nombre AS categoria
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
                          p.nombre ASC LIMIT " . $limite;
        $params[":ordenExacto"] = $busqueda;
        $params[":ordenExacto2"] = $busqueda;

        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $clave => $valor) {
            $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        return $filas;
    }

    /*=============================================
    SIGUIENTE CODIGO INTERNO SUGERIDO
    =============================================*/
    static public function mdlSiguienteCodigo()
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT MAX(CAST(SUBSTRING(codigo, 2) AS UNSIGNED)) AS ultimo
             FROM productos WHERE codigo REGEXP '^P[0-9]+$'"
        );
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        $ultimo = $fila && $fila["ultimo"] !== null ? (int)$fila["ultimo"] : 0;

        for ($i = $ultimo + 1; $i <= $ultimo + 1000; $i++) {
            $candidato = "P" . str_pad($i, 5, "0", STR_PAD_LEFT);
            if (!self::mdlObtenerPorCodigo($candidato)) {
                return $candidato;
            }
        }
        return "P" . time();
    }

    /*=============================================
    CREAR PRODUCTO
    =============================================*/
    static public function mdlCrear($d)
    {
        /* El costo inicial se valora al precio de compra sin IGV.
           Es un promedio ponderado que se recalcula en cada compra. */
        $costoInicial = round((float)($d["precio_compra"] ?? 0) / factorIgv(), 4);

        $stmt = Conexion::conectar()->prepare(
            "INSERT INTO productos
             (codigo, codigo_barras, nombre, descripcion, id_categoria, marca, unidad_medida,
              precio_compra, costo, precio_venta, stock, stock_minimo, tipo_igv, codigo_producto_sunat,
              imagen, estado, fecha_alta)
             VALUES
             (:codigo, :codigo_barras, :nombre, :descripcion, :id_categoria, :marca, :unidad_medida,
              :precio_compra, :costo, :precio_venta, :stock, :stock_minimo, :tipo_igv, :codigo_producto_sunat,
              :imagen, :estado, NOW())"
        );

        $idCategoria = $d["id_categoria"] ?: null;
        $stockInicial = (float)($d["stock"] ?? 0);

        $stmt->bindParam(":codigo", $d["codigo"], PDO::PARAM_STR);
        $stmt->bindParam(":codigo_barras", $d["codigo_barras"], PDO::PARAM_STR);
        $stmt->bindParam(":nombre", $d["nombre"], PDO::PARAM_STR);
        $stmt->bindParam(":descripcion", $d["descripcion"], PDO::PARAM_STR);
        $stmt->bindParam(":id_categoria", $idCategoria, PDO::PARAM_INT);
        $stmt->bindParam(":marca", $d["marca"], PDO::PARAM_STR);
        $stmt->bindParam(":unidad_medida", $d["unidad_medida"], PDO::PARAM_STR);
        $stmt->bindParam(":precio_compra", $d["precio_compra"]);
        $stmt->bindValue(":costo", $costoInicial);
        $stmt->bindParam(":precio_venta", $d["precio_venta"]);
        $stmt->bindParam(":stock", $stockInicial);
        $stmt->bindParam(":stock_minimo", $d["stock_minimo"]);
        $stmt->bindParam(":tipo_igv", $d["tipo_igv"], PDO::PARAM_INT);
        $stmt->bindParam(":codigo_producto_sunat", $d["codigo_producto_sunat"], PDO::PARAM_STR);
        $stmt->bindParam(":imagen", $d["imagen"], PDO::PARAM_STR);
        $stmt->bindParam(":estado", $d["estado"], PDO::PARAM_INT);

        if ($stmt->execute()) {
            $id = (int)Conexion::conectar()->lastInsertId();
            $stmt = null;

            if ($stockInicial > 0) {
                self::mdlRegistrarMovimientoInicial($id, $stockInicial, $costoInicial);
            }
            return $id;
        }
        $stmt = null;
        return false;
    }

    static private function mdlRegistrarMovimientoInicial($idProducto, $stock, $costo = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "INSERT INTO movimientos
             (id_producto, tipo, cantidad, costo_unitario, stock_anterior, stock_posterior,
              costo_anterior, costo_posterior, referencia_tipo,
              referencia_id, detalle, id_usuario, fecha)
             VALUES (:id_producto, 'INICIAL', :cantidad, :costo_unitario, 0, :posterior,
                     0, :costo_posterior, 'PRODUCTO', :id_producto,
                     'Stock inicial del producto', :usuario, NOW())"
        );
        $stmt->bindParam(":id_producto", $idProducto, PDO::PARAM_INT);
        $stmt->bindParam(":cantidad", $stock);
        $stmt->bindValue(":costo_unitario", (float)$costo);
        $stmt->bindParam(":posterior", $stock);
        $stmt->bindValue(":costo_posterior", (float)$costo);
        $usuario = isset($_SESSION["id"]) ? (int)$_SESSION["id"] : 1;
        $stmt->bindParam(":usuario", $usuario, PDO::PARAM_INT);
        $stmt->execute();
        $stmt = null;
    }

    /*=============================================
    EDITAR PRODUCTO
    =============================================*/
    static public function mdlEditar($d)
    {
        $sql = "UPDATE productos SET
                    codigo = :codigo,
                    codigo_barras = :codigo_barras,
                    nombre = :nombre,
                    descripcion = :descripcion,
                    id_categoria = :id_categoria,
                    marca = :marca,
                    unidad_medida = :unidad_medida,
                    precio_compra = :precio_compra,
                    precio_venta = :precio_venta,
                    stock_minimo = :stock_minimo,
                    tipo_igv = :tipo_igv,
                    codigo_producto_sunat = :codigo_producto_sunat,
                    estado = :estado,
                    fecha_actualizacion = NOW()";

        /* La imagen solo se toca si viene una nueva o se pide borrarla */
        if (!empty($d["imagen"])) {
            $sql .= ", imagen = :imagen";
        } elseif (!empty($d["borrar_imagen"])) {
            $sql .= ", imagen = NULL";
        }
        $sql .= " WHERE id = :id";

        $stmt = Conexion::conectar()->prepare($sql);
        $idCategoria = $d["id_categoria"] ?: null;

        $stmt->bindParam(":id", $d["id"], PDO::PARAM_INT);
        $stmt->bindParam(":codigo", $d["codigo"], PDO::PARAM_STR);
        $stmt->bindParam(":codigo_barras", $d["codigo_barras"], PDO::PARAM_STR);
        $stmt->bindParam(":nombre", $d["nombre"], PDO::PARAM_STR);
        $stmt->bindParam(":descripcion", $d["descripcion"], PDO::PARAM_STR);
        $stmt->bindParam(":id_categoria", $idCategoria, PDO::PARAM_INT);
        $stmt->bindParam(":marca", $d["marca"], PDO::PARAM_STR);
        $stmt->bindParam(":unidad_medida", $d["unidad_medida"], PDO::PARAM_STR);
        $stmt->bindParam(":precio_compra", $d["precio_compra"]);
        $stmt->bindParam(":precio_venta", $d["precio_venta"]);
        $stmt->bindParam(":stock_minimo", $d["stock_minimo"]);
        $stmt->bindParam(":tipo_igv", $d["tipo_igv"], PDO::PARAM_INT);
        $stmt->bindParam(":codigo_producto_sunat", $d["codigo_producto_sunat"], PDO::PARAM_STR);
        $stmt->bindParam(":estado", $d["estado"], PDO::PARAM_INT);
        if (!empty($d["imagen"])) {
            $stmt->bindParam(":imagen", $d["imagen"], PDO::PARAM_STR);
        }

        if ($stmt->execute()) {
            $stmt = null;
            return true;
        }
        $stmt = null;
        return false;
    }

    /*=============================================
    ACTIVAR / DESACTIVAR
    =============================================*/
    static public function mdlCambiarEstado($id, $estado)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE productos SET estado = :estado, fecha_actualizacion = NOW() WHERE id = :id"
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

    /*=============================================
    BAJA LOGICA (nunca se borra fisicamente si tiene movimientos)
    =============================================*/
    static public function mdlTieneMovimientos($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) AS total FROM movimientos WHERE id_producto = :id"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return (int)$fila["total"] > 0;
    }

    /*=============================================
    LECTURA BLOQUEANTE DEL STOCK (dentro de transaccion)
    =============================================*/
    static public function mdlStockBloqueado($id, $db = null)
    {
        $db = $db ?: Conexion::conectar();
        $stmt = $db->prepare(
            "SELECT id, codigo, nombre, stock, stock_minimo, precio_venta, estado
             FROM productos WHERE id = :id FOR UPDATE"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /*=============================================
    PRESENTACIONES POR PRODUCTO (opcional, 0 a N)
    El precio INCLUYE IGV. El factor expresa cuantas
    unidades base representa la presentacion.
    =============================================*/
    static public function mdlListarPresentaciones($idProducto, $soloActivas = true)
    {
        $sql = "SELECT id, id_producto, nombre, unidad_medida, factor, precio_venta,
                       precio_1, precio_2, precio_3, precio_default, orden, estado
                FROM producto_presentaciones WHERE id_producto = :id";
        if ($soloActivas) {
            $sql .= " AND estado = 1";
        }
        $sql .= " ORDER BY orden ASC, id ASC";

        $stmt = Conexion::conectar()->prepare($sql);
        $stmt->bindParam(":id", $idProducto, PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        return $filas ?: [];
    }

    /* Una presentacion por id (validacion en compras/ventas) */
    static public function mdlObtenerPresentacion($id, $idProducto = 0)
    {
        $sql = "SELECT id, id_producto, nombre, unidad_medida, factor, precio_venta
                FROM producto_presentaciones WHERE id = :id AND estado = 1";
        $params = [":id" => (int)$id];
        if ((int)$idProducto > 0) {
            $sql .= " AND id_producto = :id_producto";
            $params[":id_producto"] = (int)$idProducto;
        }

        $stmt = Conexion::conectar()->prepare($sql);
        $stmt->execute($params);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /* Presentaciones de varios productos de una sola consulta (POS) */
    static public function mdlPresentacionesPorProductos($ids)
    {
        $ids = array_values(array_unique(array_map("intval", (array)$ids)));
        $ids = array_filter($ids, function ($id) { return $id > 0; });
        if (!$ids) {
            return [];
        }

        $placeholders = implode(",", array_fill(0, count($ids), "?"));
        $stmt = Conexion::conectar()->prepare(
            "SELECT id, id_producto, nombre, unidad_medida, factor, precio_venta,
                    precio_1, precio_2, precio_3, precio_default, orden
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

    /* Reemplaza todas las presentaciones del producto (transaccion) */
    static public function mdlGuardarPresentaciones($idProducto, $lista)
    {
        $db = Conexion::conectar();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("DELETE FROM producto_presentaciones WHERE id_producto = :id");
            $stmt->execute([":id" => (int)$idProducto]);

            if ($lista) {
                $insertar = $db->prepare(
                    "INSERT INTO producto_presentaciones
                     (id_producto, nombre, unidad_medida, factor, precio_venta, orden)
                     VALUES (:id_producto, :nombre, :unidad, :factor, :precio, :orden)"
                );
                $orden = 0;
                foreach ($lista as $item) {
                    $orden++;
                    $insertar->execute([
                        ":id_producto" => (int)$idProducto,
                        ":nombre" => $item["nombre"],
                        ":unidad" => $item["unidad_medida"] ?? "NIU",
                        ":factor" => $item["factor"],
                        ":precio" => $item["precio_venta"],
                        ":orden" => $orden,
                    ]);
                }
            }

            $db->commit();
            return true;
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("mdlGuardarPresentaciones: " . $e->getMessage());
            return false;
        }
    }

    /* Agrega UNA presentacion al producto (alta rapida desde el POS) */
    static public function mdlAgregarPresentacion($idProducto, $nombre, $factor, $precio, $unidad = "NIU")
    {
        $db = Conexion::conectar();
        try {
            $stmt = $db->prepare(
                "SELECT COALESCE(MAX(orden), 0) FROM producto_presentaciones WHERE id_producto = :id"
            );
            $stmt->execute([":id" => (int)$idProducto]);
            $orden = ((int)$stmt->fetchColumn()) + 1;

            $stmt = $db->prepare(
                "INSERT INTO producto_presentaciones
                 (id_producto, nombre, unidad_medida, factor, precio_venta, orden)
                 VALUES (:id_producto, :nombre, :unidad, :factor, :precio, :orden)"
            );
            $stmt->execute([
                ":id_producto" => (int)$idProducto,
                ":nombre" => $nombre,
                ":unidad" => $unidad !== "" ? $unidad : "NIU",
                ":factor" => $factor,
                ":precio" => $precio,
                ":orden" => $orden,
            ]);

            return ["ok" => true, "id" => (int)$db->lastInsertId()];
        } catch (PDOException $e) {
            if ($e->getCode() === "23000") {
                return ["ok" => false, "msg" => "Ya existe una presentacion con ese nombre."];
            }
            error_log("mdlAgregarPresentacion: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo guardar la presentacion."];
        }
    }

    /*=============================================
    RESUMEN PARA EL DASHBOARD
    =============================================*/
    static public function mdlResumen()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(estado = 1), 0) AS activos,
                    COALESCE(SUM(estado = 0), 0) AS inactivos,
                    COALESCE(SUM(stock <= stock_minimo AND stock_minimo > 0), 0) AS bajo_stock,
                    COALESCE(SUM(stock * costo), 0) AS valor_inventario
             FROM productos"
        );
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila;
    }
}
