<?php

require_once __DIR__ . "/../modelo/productos.modelo.php";
require_once __DIR__ . "/../modelo/categorias.modelo.php";
require_once __DIR__ . "/../modelo/imagenes.modelo.php";

/*=============================================
CONTROLADOR DE PRODUCTOS
=============================================*/

class ControladorProductos
{
    /* Unidades admitidas (guia NubeFact JSON/TXT: 2 a 5 caracteres;
       NIU = producto, ZZ = servicio; el resto deben existir en la
       cuenta de NubeFact). Las usan producto y presentaciones. */
    const UNIDADES = ["NIU", "ZZ", "KG", "GR", "L", "ML", "UND", "CJA", "PAQ", "BOLSA", "DOC", "BOT", "GL"];

    /*---------------------------------------------
    VALIDACION EN SERVIDOR
    ---------------------------------------------*/

    static private function ctrValidar($d, $esEdicion = false)
    {
        $errores = [];

        $nombre = limpiarTexto($d["nombre"] ?? "", 150);
        if ($nombre === "" || mb_strlen($nombre) < 2) {
            $errores["nombre"] = "El nombre del producto es obligatorio.";
        }

        $codigo = limpiarTexto($d["codigo"] ?? "", 30);
        if ($codigo === "" && !$esEdicion) {
            $codigo = ModeloProductos::mdlSiguienteCodigo();
        }
        if ($codigo === "") {
            $errores["codigo"] = "No se pudo generar el codigo interno.";
        }

        $codigoBarras = limpiarTexto($d["codigo_barras"] ?? "", 20);
        if ($codigoBarras !== "" && !preg_match('/^[A-Za-z0-9\-\s]+$/', $codigoBarras)) {
            $errores["codigo_barras"] = "El codigo de barras solo puede contener letras, numeros, guiones o espacios.";
        }

        $precioVenta = soloNumero($d["precio_venta"] ?? 0);
        if ($precioVenta < 0) {
            $errores["precio_venta"] = "El precio de venta no puede ser negativo.";
        }

        $precioCompra = soloNumero($d["precio_compra"] ?? 0);
        if ($precioCompra < 0) {
            $errores["precio_compra"] = "El precio de compra no puede ser negativo.";
        }

        $stock = soloNumero($d["stock"] ?? 0);
        if ($stock < 0) {
            $errores["stock"] = "El stock no puede ser negativo.";
        }

        $stockMinimo = soloNumero($d["stock_minimo"] ?? 0);
        if ($stockMinimo < 0) {
            $errores["stock_minimo"] = "El stock minimo no puede ser negativo.";
        }

        $tipoIgv = (int)($d["tipo_igv"] ?? 1);
        if (!in_array($tipoIgv, [1, 8, 9], true)) {
            $errores["tipo_igv"] = "Tipo de afectacion al IGV invalido (1, 8 o 9).";
        }

        $unidadesPermitidas = self::UNIDADES;
        $unidad = strtoupper(limpiarTexto($d["unidad_medida"] ?? "NIU", 10));
        if ($unidad === "") {
            $unidad = "NIU";
        }
        if (!in_array($unidad, $unidadesPermitidas, true)) {
            $errores["unidad_medida"] = "Unidad de medida no admitida.";
        }

        $idCategoria = (int)($d["id_categoria"] ?? 0);
        if ($idCategoria > 0 && !ModeloCategorias::mdlObtener($idCategoria)) {
            $errores["id_categoria"] = "La categoria seleccionada no existe.";
        }

        /* Presentaciones (opcional). Vienen como JSON en $d["presentaciones"].
           El precio de cada presentacion INCLUYE IGV. Si no se envia el campo,
           el producto queda exactamente como antes (unidad base). */
        $presentaciones = null;
        if (array_key_exists("presentaciones", $d)) {
            $presentaciones = [];
            $crudos = $d["presentaciones"];
            if (is_string($crudos)) {
                $decodificado = json_decode($crudos, true);
                $crudos = is_array($decodificado) ? $decodificado : [];
            }
            if (!is_array($crudos)) {
                $crudos = [];
            }

            if (count($crudos) > 20) {
                $errores["presentaciones"] = "Un producto admite maximo 20 presentaciones.";
            } else {
                $vistos = [];
                foreach ($crudos as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $nombre = mb_strtoupper(limpiarTexto(trim((string)($item["nombre"] ?? "")), 30));
                    $nombre = trim(preg_replace('/\s+/', ' ', $nombre));
                    $factor = soloNumero($item["factor"] ?? 0);
                    $precio = soloNumero($item["precio_venta"] ?? 0);
                    /* Unidad NubeFact de la presentacion; si no viene,
                       hereda la unidad base del producto. */
                    $unidadPres = strtoupper(limpiarTexto(trim((string)($item["unidad_medida"] ?? "")), 10));
                    if ($unidadPres === "") {
                        $unidadPres = $unidad;
                    }

                    if ($nombre === "") {
                        $errores["presentaciones"] = "Cada presentacion debe tener nombre.";
                        break;
                    }
                    if (isset($vistos[$nombre])) {
                        $errores["presentaciones"] = "Presentacion repetida: " . $nombre . ".";
                        break;
                    }
                    if ($factor <= 0 || $factor > 1000000) {
                        $errores["presentaciones"] = "El factor de '" . $nombre
                            . "' debe estar entre 0 y 1,000,000 unidades base.";
                        break;
                    }
                    if ($precio < 0) {
                        $errores["presentaciones"] = "El precio de '" . $nombre . "' no puede ser negativo.";
                        break;
                    }
                    if (!in_array($unidadPres, self::UNIDADES, true)) {
                        $errores["presentaciones"] = "Unidad de medida no admitida en '" . $nombre
                            . "' (usa las mismas del producto).";
                        break;
                    }

                    $vistos[$nombre] = true;
                    $presentaciones[] = [
                        "nombre" => $nombre,
                        "unidad_medida" => $unidadPres,
                        "factor" => round($factor, 3),
                        "precio_venta" => money($precio),
                    ];
                }
            }
        }

        $estado = (int)($d["estado"] ?? 1);
        $estado = $estado === 0 ? 0 : 1;

        /* Unicidad de codigo interno y de barras */
        $existe = ModeloProductos::mdlObtenerPorCodigo($codigo);
        if ($existe && (int)$existe["id"] !== (int)($d["id"] ?? 0)) {
            $errores["codigo"] = "Ya existe otro producto con ese codigo.";
        }
        if ($codigoBarras !== "") {
            $existeBarras = ModeloProductos::mdlObtenerPorCodigo($codigoBarras);
            if ($existeBarras && (int)$existeBarras["id"] !== (int)($d["id"] ?? 0)) {
                $errores["codigo_barras"] = "Ya existe otro producto con ese codigo de barras.";
            }
        }

        return [
            "errores" => $errores,
            "presentaciones" => $presentaciones,
            "datos" => [
                "codigo" => $codigo,
                "codigo_barras" => $codigoBarras,
                "nombre" => $nombre,
                "descripcion" => limpiarTexto($d["descripcion"] ?? "", 500),
                "id_categoria" => $idCategoria,
                "marca" => limpiarTexto($d["marca"] ?? "", 60),
                "unidad_medida" => $unidad,
                "precio_compra" => money($precioCompra),
                "precio_venta" => money($precioVenta),
                "stock" => $stock,
                "stock_minimo" => $stockMinimo,
                "tipo_igv" => $tipoIgv,
                "codigo_producto_sunat" => limpiarTexto($d["codigo_producto_sunat"] ?? "", 8),
                "estado" => $estado,
                "imagen" => null,
            ],
        ];
    }

    /*=============================================
    LISTADO (render de la vista)
    =============================================*/
    static public function ctrListar($filtros = [])
    {
        $resultado = ModeloProductos::mdlListar($filtros);
        $ids = array_column($resultado["datos"], "id");
        $presentaciones = ModeloProductos::mdlPresentacionesPorProductos($ids);
        foreach ($resultado["datos"] as $i => $fila) {
            $resultado["datos"][$i]["imagen_full"] = $fila["imagen"] ?: "";
            $resultado["datos"][$i]["imagen_mini"] = $fila["imagen"] ? ModeloImagenes::mdlThumb($fila["imagen"]) : "";
            $resultado["datos"][$i]["presentaciones"] = $presentaciones[(int)$fila["id"]] ?? [];
        }
        return $resultado;
    }

    static public function ctrCategorias($soloActivas = false)
    {
        return ModeloCategorias::mdlListar($soloActivas);
    }

    /*=============================================
    SIGUIENTE CODIGO (AJAX)
    =============================================*/
    static public function ctrSiguienteCodigo()
    {
        return ["codigo" => ModeloProductos::mdlSiguienteCodigo()];
    }

    /*=============================================
    OBTENER UN PRODUCTO (AJAX, precarga de edicion)
    =============================================*/
    static public function ctrObtener($id)
    {
        $producto = ModeloProductos::mdlObtener((int)$id);
        if (!$producto) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }
        if ($producto["imagen"]) {
            $producto["imagen_full"] = $producto["imagen"];
            $producto["imagen_mini"] = ModeloImagenes::mdlThumb($producto["imagen"]);
            $producto["thumb"] = $producto["imagen_mini"];
        } else {
            $producto["imagen_full"] = "";
            $producto["imagen_mini"] = "";
        }
        $producto["presentaciones"] = ModeloProductos::mdlListarPresentaciones((int)$id, false);
        return ["ok" => true, "producto" => $producto];
    }

    /*=============================================
    CREAR PRODUCTO
    =============================================*/
    static public function ctrCrear($datos, $archivo = null)
    {
        $validacion = self::ctrValidar($datos, false);
        if ($validacion["errores"]) {
            return ["ok" => false, "msg" => "Revisa los campos marcados.", "errores" => $validacion["errores"]];
        }

        $nuevos = $validacion["datos"];

        try {
            $id = ModeloProductos::mdlCrear($nuevos);
            if (!$id) {
                return ["ok" => false, "msg" => "No se pudo registrar el producto."];
            }

            if ($validacion["presentaciones"] !== null
                && !ModeloProductos::mdlGuardarPresentaciones($id, $validacion["presentaciones"])) {
                return ["ok" => false, "msg" => "El producto se creo, pero no se pudieron guardar las presentaciones."];
            }

            if ($archivo && isset($archivo["error"]) && $archivo["error"] !== UPLOAD_ERR_NO_FILE) {
                try {
                    /* Frontera de seguridad: el archivo debe provenir de una
                       subida real de HTTP (nunca de una ruta arbitraria). */
                    if (!isset($archivo["tmp_name"]) || !is_uploaded_file($archivo["tmp_name"])) {
                        throw new Exception("Archivo invalido.");
                    }
                    $ruta = ModeloImagenes::mdlSubirProducto($archivo, $id);
                    if ($ruta) {
                        ModeloProductos::mdlEditar(array_merge($nuevos, ["id" => $id, "imagen" => $ruta]));
                    }
                } catch (Exception $e) {
                    auditar("PRODUCTO_IMAGEN_ERROR", "productos", $id, ["error" => $e->getMessage()]);
                }
            }

            auditar("PRODUCTO_CREAR", "productos", $id, ["codigo" => $nuevos["codigo"], "nombre" => $nuevos["nombre"]]);
            return ["ok" => true, "msg" => "Producto registrado correctamente.", "id" => $id];
        } catch (Exception $e) {
            error_log("Productos ctrCrear: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo registrar el producto."];
        }
    }

    /*=============================================
    EDITAR PRODUCTO
    =============================================*/
    static public function ctrEditar($datos, $archivo = null, $imagenActual = "")
    {
        $id = (int)($datos["id"] ?? 0);
        $producto = ModeloProductos::mdlObtener($id);
        if (!$producto) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }

        $validacion = self::ctrValidar($datos, true);
        if ($validacion["errores"]) {
            return ["ok" => false, "msg" => "Revisa los campos marcados.", "errores" => $validacion["errores"]];
        }

        $nuevos = $validacion["datos"];
        $nuevos["id"] = $id;
        $nuevos["imagen"] = null;

        try {
            if ($archivo && isset($archivo["error"]) && $archivo["error"] !== UPLOAD_ERR_NO_FILE) {
                $ruta = ModeloImagenes::mdlSubirProducto($archivo, $id);
                if ($ruta) {
                    if ($producto["imagen"]) {
                        ModeloImagenes::mdlEliminarProducto($producto["imagen"]);
                    }
                    $nuevos["imagen"] = $ruta;
                }
            }

            if (!ModeloProductos::mdlEditar($nuevos)) {
                return ["ok" => false, "msg" => "No se pudo actualizar el producto."];
            }

            if ($validacion["presentaciones"] !== null
                && !ModeloProductos::mdlGuardarPresentaciones($id, $validacion["presentaciones"])) {
                return ["ok" => false, "msg" => "El producto se actualizo, pero no se pudieron guardar las presentaciones."];
            }

            auditar("PRODUCTO_EDITAR", "productos", $id, ["codigo" => $nuevos["codigo"]]);
            return ["ok" => true, "msg" => "Producto actualizado correctamente."];
        } catch (PDOException $e) {
            error_log("Productos ctrEditar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo actualizar el producto."];
        } catch (Exception $e) {
            return ["ok" => false, "msg" => "No se pudo actualizar el producto: " . $e->getMessage()];
        }
    }

    /*=============================================
    ACTIVAR / DESACTIVAR
    =============================================*/
    static public function ctrCambiarEstado($id, $estado)
    {
        $id = (int)$id;
        if (!ModeloProductos::mdlObtener($id)) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }
        $estado = (int)$estado === 1 ? 1 : 0;
        if (!ModeloProductos::mdlCambiarEstado($id, $estado)) {
            return ["ok" => false, "msg" => "No se pudo cambiar el estado."];
        }
        auditar("PRODUCTO_ESTADO", "productos", $id, ["estado" => $estado]);
        return ["ok" => true, "msg" => $estado ? "Producto activado." : "Producto desactivado."];
    }

    /*=============================================
    ELIMINAR IMAGEN
    =============================================*/
    static public function ctrEliminarImagen($id)
    {
        $id = (int)$id;
        $producto = ModeloProductos::mdlObtener($id);
        if (!$producto) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }
        if (!$producto["imagen"]) {
            return ["ok" => false, "msg" => "El producto no tiene imagen."];
        }
        ModeloImagenes::mdlEliminarProducto($producto["imagen"]);
        ModeloProductos::mdlEditar([
            "id" => $id,
            "codigo" => $producto["codigo"],
            "codigo_barras" => $producto["codigo_barras"],
            "nombre" => $producto["nombre"],
            "descripcion" => $producto["descripcion"],
            "id_categoria" => $producto["id_categoria"],
            "marca" => $producto["marca"],
            "unidad_medida" => $producto["unidad_medida"],
            "precio_compra" => $producto["precio_compra"],
            "precio_venta" => $producto["precio_venta"],
            "stock_minimo" => $producto["stock_minimo"],
            "tipo_igv" => $producto["tipo_igv"],
            "codigo_producto_sunat" => $producto["codigo_producto_sunat"],
            "estado" => $producto["estado"],
            "imagen" => "",
            "borrar_imagen" => true,
        ]);
        auditar("PRODUCTO_IMAGEN_ELIMINAR", "productos", $id);
        return ["ok" => true, "msg" => "Imagen eliminada."];
    }

    /*=============================================
    GALERIA DE IMAGENES
    Cada producto admite varias imagenes; una de ellas es la
    portada (columna productos.imagen).
    =============================================*/
    static public function ctrListarImagenes($idProducto)
    {
        $idProducto = (int)$idProducto;
        $producto = ModeloProductos::mdlObtener($idProducto);
        if (!$producto) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }
        return ["ok" => true, "imagenes" => ModeloImagenes::mdlListar($idProducto)];
    }

    static public function ctrSubirImagen($idProducto, $archivo)
    {
        $idProducto = (int)$idProducto;
        if (!ModeloProductos::mdlObtener($idProducto)) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }

        /* Frontera de seguridad: el archivo debe provenir de una subida real */
        if (!is_array($archivo) || !isset($archivo["error"]) || $archivo["error"] !== UPLOAD_ERR_OK
            || !isset($archivo["tmp_name"]) || !is_uploaded_file($archivo["tmp_name"])) {
            return ["ok" => false, "msg" => "No se recibio ninguna imagen valida."];
        }

        try {
            $resultado = ModeloImagenes::mdlSubirAdicional($archivo, $idProducto);
        } catch (PDOException $e) {
            error_log("Productos ctrSubirImagen: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo procesar la imagen."];
        } catch (Exception $e) {
            auditar("PRODUCTO_IMAGEN_ERROR", "productos", $idProducto, ["error" => $e->getMessage()]);
            return ["ok" => false, "msg" => $e->getMessage()];
        }

        auditar("PRODUCTO_IMAGEN_AGREGAR", "productos", $idProducto, ["ruta" => $resultado["ruta"]]);

        return [
            "ok" => true,
            "id" => (int)$resultado["id"],
            "imagenes" => ModeloImagenes::mdlListar($idProducto),
            "msg" => "Imagen agregada al producto.",
        ];
    }

    static public function ctrEliminarImagenGaleria($idImagen, $idProducto)
    {
        $idImagen = (int)$idImagen;
        $idProducto = (int)$idProducto;

        if ($idImagen <= 0) {
            return ["ok" => false, "msg" => "Imagen no valida."];
        }
        if (!ModeloProductos::mdlObtener($idProducto)) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }

        try {
            ModeloImagenes::mdlEliminarImagen($idImagen, $idProducto);
        } catch (PDOException $e) {
            error_log("Productos ctrEliminarImagenGaleria: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo eliminar la imagen."];
        } catch (Exception $e) {
            return ["ok" => false, "msg" => $e->getMessage()];
        }

        auditar("PRODUCTO_IMAGEN_ELIMINAR", "productos", $idProducto, ["id_imagen" => $idImagen]);

        return [
            "ok" => true,
            "imagenes" => ModeloImagenes::mdlListar($idProducto),
            "msg" => "Imagen eliminada.",
        ];
    }

    static public function ctrMarcarPrincipal($idImagen, $idProducto)
    {
        $idImagen = (int)$idImagen;
        $idProducto = (int)$idProducto;

        if ($idImagen <= 0) {
            return ["ok" => false, "msg" => "Imagen no valida."];
        }
        if (!ModeloProductos::mdlObtener($idProducto)) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }

        try {
            ModeloImagenes::mdlMarcarPrincipal($idImagen, $idProducto);
        } catch (PDOException $e) {
            error_log("Productos ctrMarcarPrincipal: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo actualizar la portada."];
        } catch (Exception $e) {
            return ["ok" => false, "msg" => $e->getMessage()];
        }

        auditar("PRODUCTO_IMAGEN_PORTADA", "productos", $idProducto, ["id_imagen" => $idImagen]);

        return [
            "ok" => true,
            "imagenes" => ModeloImagenes::mdlListar($idProducto),
            "msg" => "Portada actualizada.",
        ];
    }

    /*=============================================
    AGREGAR UNA PRESENTACION (alta rapida desde el POS)
    =============================================*/
    static public function ctrAgregarPresentacion($idProducto, $d)
    {
        $idProducto = (int)$idProducto;
        $producto = $idProducto > 0 ? ModeloProductos::mdlObtener($idProducto) : null;
        if (!$producto) {
            return ["ok" => false, "msg" => "Producto no encontrado."];
        }

        $nombre = mb_strtoupper(limpiarTexto(trim((string)($d["nombre"] ?? "")), 30));
        $nombre = trim(preg_replace('/\s+/', ' ', $nombre));
        $factor = soloNumero($d["factor"] ?? 0);
        $precio = soloNumero($d["precio_venta"] ?? 0);
        /* Unidad NubeFact; por defecto la del producto */
        $unidad = strtoupper(limpiarTexto(trim((string)($d["unidad_medida"] ?? "")), 10));
        if ($unidad === "") {
            $unidad = strtoupper((string)$producto["unidad_medida"]) ?: "NIU";
        }

        if ($nombre === "") {
            return ["ok" => false, "msg" => "Indica el nombre de la presentacion."];
        }
        if ($factor <= 0 || $factor > 1000000) {
            return ["ok" => false, "msg" => "Las unidades base deben estar entre 0 y 1,000,000."];
        }
        if ($precio < 0) {
            return ["ok" => false, "msg" => "El precio no puede ser negativo."];
        }
        if (!in_array($unidad, self::UNIDADES, true)) {
            return ["ok" => false, "msg" => "Unidad de medida no admitida (usa las mismas del producto)."];
        }

        $resultado = ModeloProductos::mdlAgregarPresentacion(
            $idProducto,
            $nombre,
            round($factor, 3),
            money($precio),
            $unidad
        );
        if (!$resultado["ok"]) {
            return $resultado;
        }

        auditar("PRODUCTO_PRESENTACION_AGREGAR", "producto_presentaciones", $resultado["id"], [
            "id_producto" => $idProducto,
            "nombre" => $nombre,
            "unidad_medida" => $unidad,
            "factor" => round($factor, 3),
            "precio_venta" => money($precio),
        ]);

        return [
            "ok" => true,
            "msg" => "Presentacion '" . $nombre . "' agregada.",
            "presentacion" => [
                "id" => $resultado["id"],
                "id_producto" => $idProducto,
                "nombre" => $nombre,
                "unidad_medida" => $unidad,
                "factor" => round($factor, 3),
                "precio_venta" => money($precio),
            ],
        ];
    }

    /*=============================================
    BUSQUEDA PARA EL POS
    =============================================*/
    static public function ctrBuscarPOS($busqueda, $limite = 30)
    {
        return ModeloProductos::mdlBuscarPOS($busqueda, $limite);
    }

    /*=============================================
    RESUMEN
    =============================================*/
    static public function ctrResumen()
    {
        return ModeloProductos::mdlResumen();
    }
}
