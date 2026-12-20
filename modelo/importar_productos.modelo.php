<?php

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/categorias.modelo.php";

/*=============================================
IMPORTACION MASIVA DE PRODUCTOS (CSV)

Formato del archivo (primera fila = encabezados):
  codigo;nombre;precio_compra;precio_venta;stock;stock_minimo;categoria;
  codigo_barras;unidad_medida;marca;tipo_igv;codigo_producto_sunat;descripcion

El separador puede ser ";" o "," (se detecta automaticamente).
El importador trabaja en dos pasos:
  1. el archivo se sube y se valida (previsualizacion)
  2. se confirma la importacion de las filas validas
Las filas se insertan dentro de una transaccion.
=============================================*/

class ModeloImportarProductos
{
    const ENCABEZADOS = [
        "codigo", "nombre", "precio_compra", "precio_venta", "stock", "stock_minimo",
        "categoria", "codigo_barras", "unidad_medida", "marca", "tipo_igv",
        "codigo_producto_sunat", "descripcion",
    ];

    const UNIDADES = ["NIU", "ZZ", "KG", "GR", "L", "ML", "UND", "CJA", "PAQ", "BOLSA", "DOC", "BOT", "GL"];
    const MAX_FILAS = 5000;

    /*---------------------------------------------
    LECTURA DEL ARCHIVO
    ---------------------------------------------*/
    static public function mdlLeerArchivo($rutaTmp, $nombreOriginal = "")
    {
        if (!is_file($rutaTmp) || !is_readable($rutaTmp)) {
            return ["ok" => false, "msg" => "El archivo no se recibio correctamente."];
        }

        $extension = strtolower(pathinfo((string)$nombreOriginal, PATHINFO_EXTENSION));
        if (!in_array($extension, ["csv", "txt"], true)) {
            return ["ok" => false, "msg" => "Solo se admiten archivos CSV."];
        }

        $contenido = file_get_contents($rutaTmp);
        if ($contenido === false || trim($contenido) === "") {
            return ["ok" => false, "msg" => "El archivo esta vacio."];
        }

        /* Excel en Windows suele exportar en Windows-1252 con BOM. */
        if (substr($contenido, 0, 3) === "\xEF\xBB\xBF") {
            $contenido = substr($contenido, 3);
        }
        if (!mb_check_encoding($contenido, "UTF-8")) {
            $contenido = mb_convert_encoding($contenido, "UTF-8", "Windows-1252");
        }
        $contenido = str_replace(["\r\n", "\r"], "\n", $contenido);

        $lineas = explode("\n", $contenido);
        $delimitador = self::mdlDetectarDelimitador($lineas[0]);
        unset($lineas[0]);

        $filas = [];
        foreach ($lineas as $i => $linea) {
            if (trim($linea) === "") {
                continue;
            }
            $valores = str_getcsv($linea, $delimitador);
            if (!is_array($valores)) {
                continue;
            }
            $filas[] = array_map(function ($v) {
                return trim((string)$v);
            }, $valores);
            if (count($filas) > self::MAX_FILAS) {
                return ["ok" => false, "msg" => "El archivo supera el maximo de " . self::MAX_FILAS . " filas."];
            }
        }

        if (!count($filas)) {
            return ["ok" => false, "msg" => "El archivo no contiene filas de datos."];
        }

        return ["ok" => true, "filas" => $filas, "delimitador" => $delimitador];
    }

    static private function mdlDetectarDelimitador($primeraLinea)
    {
        $puntoYComa = substr_count($primeraLinea, ";");
        $coma = substr_count($primeraLinea, ",");
        return ($coma > $puntoYComa) ? "," : ";";
    }

    /*---------------------------------------------
    VALIDACION DE LAS FILAS
    Devuelve las filas validas (para insertar) y las rechazadas (con motivo).
    ---------------------------------------------*/
    static public function mdlValidar($filas)
    {
        $categorias = [];
        foreach (ModeloCategorias::mdlListar(false, "") as $c) {
            $categorias[mb_strtoupper($c["nombre"])] = (int)$c["id"];
        }

        $validas = [];
        $errores = [];
        $codigosVistos = [];

        foreach ($filas as $i => $fila) {
            $numero = $i + 1;
            $fila = array_pad($fila, count(self::ENCABEZADOS), "");
            $fila = array_slice($fila, 0, count(self::ENCABEZADOS));
            $datos = array_combine(self::ENCABEZADOS, $fila);

            $error = [];

            $codigo = mb_substr($datos["codigo"], 0, 30);
            if ($codigo === "") {
                $error[] = "falta el codigo";
            } elseif (isset($codigosVistos[$codigo])) {
                $error[] = "el codigo esta repetido en el archivo";
            } else {
                $codigosVistos[$codigo] = true;
            }

            $nombre = mb_substr($datos["nombre"], 0, 150);
            if (mb_strlen($nombre) < 2) {
                $error[] = "el nombre es obligatorio";
            }

            $precioCompra = self::mdlNumero($datos["precio_compra"]);
            $precioVenta = self::mdlNumero($datos["precio_venta"]);
            if ($precioVenta <= 0) {
                $error[] = "el precio de venta debe ser mayor a cero";
            }
            if ($precioCompra < 0 || $precioCompra > 999999) {
                $error[] = "el precio de compra no es valido";
            }

            $stock = self::mdlNumero($datos["stock"]);
            $stockMinimo = self::mdlNumero($datos["stock_minimo"]);
            if ($stock < 0 || $stock > 999999) {
                $error[] = "el stock no es valido";
            }
            if ($stockMinimo < 0) {
                $error[] = "el stock minimo no es valido";
            }

            $idCategoria = null;
            $categoria = mb_substr($datos["categoria"], 0, 80);
            if ($categoria !== "") {
                $clave = mb_strtoupper($categoria);
                if (isset($categorias[$clave])) {
                    $idCategoria = $categorias[$clave];
                } else {
                    /* La categoria se crea para no perder informacion. */
                    $nuevo = ModeloCategorias::mdlCrear($categoria);
                    if ($nuevo) {
                        $categorias[$clave] = (int)$nuevo;
                        $idCategoria = (int)$nuevo;
                    }
                }
            }

            $unidad = mb_strtoupper(mb_substr($datos["unidad_medida"], 0, 10));
            if ($unidad === "") {
                $unidad = "NIU";
            } elseif (!in_array($unidad, self::UNIDADES, true)) {
                $error[] = "unidad de medida no valida (" . $unidad . ")";
            }

            $tipoIgv = (int)$datos["tipo_igv"];
            if ($tipoIgv === 0) {
                $tipoIgv = 1;
            }
            if (!in_array($tipoIgv, [1, 8, 9], true)) {
                $error[] = "tipo de IGV no valido (use 1, 8 o 9)";
            }

            $codigoBarras = mb_substr(preg_replace('/\s+/', '', $datos["codigo_barras"]), 0, 20);
            $codigoSunat = mb_substr($datos["codigo_producto_sunat"], 0, 8);
            if ($codigoSunat !== "" && !preg_match('/^\d{8}$/', $codigoSunat)) {
                $error[] = "el codigo SUNAT debe tener 8 digitos";
            }

            if ($error) {
                $errores[] = [
                    "linea" => $numero,
                    "codigo" => $codigo,
                    "nombre" => $nombre,
                    "motivo" => implode("; ", $error),
                ];
                continue;
            }

            $validas[] = [
                "codigo" => $codigo,
                "codigo_barras" => $codigoBarras !== "" ? $codigoBarras : null,
                "nombre" => $nombre,
                "descripcion" => mb_substr($datos["descripcion"], 0, 500),
                "id_categoria" => $idCategoria,
                "marca" => mb_substr($datos["marca"], 0, 60),
                "unidad_medida" => $unidad,
                "precio_compra" => $precioCompra,
                "precio_venta" => $precioVenta,
                "stock" => $stock,
                "stock_minimo" => $stockMinimo,
                "tipo_igv" => $tipoIgv,
                "codigo_producto_sunat" => $codigoSunat !== "" ? $codigoSunat : null,
            ];
        }

        /* Descarta las filas cuyo codigo ya existe en la base. */
        $finales = [];
        $rechazadas = $errores;
        foreach ($validas as $fila) {
            if (self::mdlCodigoExiste($fila["codigo"])) {
                $rechazadas[] = [
                    "linea" => 0,
                    "codigo" => $fila["codigo"],
                    "nombre" => $fila["nombre"],
                    "motivo" => "el codigo ya existe en la base de datos",
                ];
                continue;
            }
            $finales[] = $fila;
        }

        return ["validas" => $finales, "errores" => $rechazadas];
    }

    static private function mdlNumero($valor)
    {
        $valor = str_replace([" ", "S/", "S/."], "", trim((string)$valor));
        if ($valor === "" || !is_numeric($valor)) {
            return 0.0;
        }
        return (float)$valor;
    }

    static private function mdlCodigoExiste($codigo)
    {
        $stmt = Conexion::conectar()->prepare("SELECT id FROM productos WHERE codigo = :codigo LIMIT 1");
        $stmt->bindValue(":codigo", $codigo, PDO::PARAM_STR);
        $stmt->execute();
        $existe = (bool)$stmt->fetchColumn();
        $stmt = null;
        return $existe;
    }

    /*---------------------------------------------
    INSERCION (transaccional)
    ---------------------------------------------*/
    static public function mdlInsertar($filas)
    {
        if (!count($filas)) {
            return ["ok" => false, "msg" => "No hay filas validas para importar."];
        }

        $db = Conexion::conectar();
        $insertadas = 0;
        $omitidas = 0;

        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                "INSERT INTO productos
                 (codigo, codigo_barras, nombre, descripcion, id_categoria, marca, unidad_medida,
                  precio_compra, precio_venta, stock, stock_minimo, tipo_igv, codigo_producto_sunat,
                  imagen, estado, fecha_alta)
                 VALUES
                 (:codigo, :codigo_barras, :nombre, :descripcion, :id_categoria, :marca, :unidad_medida,
                  :precio_compra, :precio_venta, :stock, :stock_minimo, :tipo_igv, :codigo_producto_sunat,
                  NULL, 1, NOW())"
            );

            $stmtKardex = $db->prepare(
                "INSERT INTO movimientos
                 (id_producto, tipo, cantidad, stock_anterior, stock_posterior,
                  referencia_tipo, referencia_id, detalle, id_usuario, fecha)
                 VALUES
                 (:id_producto, 'INICIAL', :cantidad, 0, :cantidad,
                  'IMPORTACION', NULL, :detalle, :id_usuario, NOW())"
            );

            foreach ($filas as $fila) {
                try {
                    $stmt->execute([
                        ":codigo" => $fila["codigo"],
                        ":codigo_barras" => $fila["codigo_barras"],
                        ":nombre" => $fila["nombre"],
                        ":descripcion" => $fila["descripcion"],
                        ":id_categoria" => $fila["id_categoria"],
                        ":marca" => $fila["marca"],
                        ":unidad_medida" => $fila["unidad_medida"],
                        ":precio_compra" => $fila["precio_compra"],
                        ":precio_venta" => $fila["precio_venta"],
                        ":stock" => $fila["stock"],
                        ":stock_minimo" => $fila["stock_minimo"],
                        ":tipo_igv" => $fila["tipo_igv"],
                        ":codigo_producto_sunat" => $fila["codigo_producto_sunat"],
                    ]);
                    $idProducto = (int)$db->lastInsertId();

                    if ((float)$fila["stock"] > 0) {
                        $stmtKardex->execute([
                            ":id_producto" => $idProducto,
                            ":cantidad" => (float)$fila["stock"],
                            ":detalle" => "Carga inicial por importacion masiva",
                            ":id_usuario" => (int)($_SESSION["id"] ?? 0),
                        ]);
                    }

                    $insertadas++;
                } catch (PDOException $e) {
                    if (strpos($e->getMessage(), "uk_productos_codigo") !== false) {
                        $omitidas++;
                        continue;
                    }
                    throw $e;
                }
            }

            $db->commit();

            return [
                "ok" => true,
                "insertadas" => $insertadas,
                "omitidas" => $omitidas,
                "msg" => "Importacion completada: $insertadas productos insertados"
                    . ($omitidas > 0 ? ", $omitidas omitidos por codigo duplicado." : "."),
            ];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("ImportarProductos mdlInsertar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo completar la importacion. Se deshizo todo."];
        }
    }
}
