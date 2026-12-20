<?php

require_once __DIR__ . "/../modelo/compras.modelo.php";
require_once __DIR__ . "/../modelo/proveedores.modelo.php";
require_once __DIR__ . "/../modelo/configuracion.modelo.php";
require_once __DIR__ . "/../modelo/productos.modelo.php";

/*=============================================
CONTROLADOR DE COMPRAS
=============================================*/

class ControladorCompras
{
    const TIPOS_COMPROBANTE = ["FACTURA", "BOLETA", "GUIA_REMISION", "NOTA_CREDITO", "TICKET", "OTRO"];
    const FORMAS_PAGO = ["CONTADO", "CREDITO", "TRANSFERENCIA", "OTRO"];
    /* Metodos para registrar pagos de compras a credito */
    const METODOS_PAGO_COMPRA = ["EFECTIVO", "TRANSFERENCIA", "OTRO"];
    const MAX_LINEAS = 100;

    /*---------------------------------------------
    LISTADOS Y CONSULTAS
    ---------------------------------------------*/
    static public function ctrListar($filtros = [])
    {
        $filtros["estado"] = strtoupper(trim((string)($filtros["estado"] ?? "")));
        $filtros["fecha_desde"] = self::ctrFechaValida($filtros["fecha_desde"] ?? "");
        $filtros["fecha_hasta"] = self::ctrFechaValida($filtros["fecha_hasta"] ?? "");
        $filtros["pagina"] = max(1, (int)($filtros["pagina"] ?? 1));
        $filtros["porPagina"] = max(1, min(100, (int)($filtros["porPagina"] ?? 15)));
        return ModeloCompras::mdlListar($filtros);
    }

    static public function ctrObtener($id)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Compra no valida."];
        }

        $compra = ModeloCompras::mdlObtener($id);
        if (!$compra) {
            return ["ok" => false, "msg" => "La compra solicitada no existe."];
        }

        $compra["editable"] = ($compra["estado"] === "BORRADOR");
        $compra["anulable"] = ($compra["estado"] === "REGISTRADA");
        $compra["subtotal"] = (float)$compra["subtotal"];
        $compra["igv"] = (float)$compra["igv"];
        $compra["total"] = (float)$compra["total"];

        /* Presentaciones de los productos del detalle (para el selector
           de unidad de compra al editar el borrador). */
        $idsProductos = [];
        foreach ($compra["detalle"] as $fila) {
            if (!empty($fila["id_producto"])) {
                $idsProductos[] = (int)$fila["id_producto"];
            }
        }
        $presentaciones = ModeloProductos::mdlPresentacionesPorProductos($idsProductos);
        foreach ($compra["detalle"] as $i => $fila) {
            $compra["detalle"][$i]["presentaciones"] =
                $presentaciones[(int)$fila["id_producto"]] ?? [];
        }

        /* Cuentas por pagar: pagos y saldo (solo credito registrado) */
        $compra["pagos"] = ModeloCompras::mdlPagos((int)$compra["id"]);
        $compra["saldo"] = ModeloCompras::mdlSaldoCompra($compra);

        return ["ok" => true, "compra" => $compra];
    }

    static public function ctrBuscarProductos($busqueda, $limite = 20)
    {
        return ModeloCompras::mdlBuscarProductos($busqueda, $limite);
    }

    static public function ctrMetadatos()
    {
        $igv = (float)ModeloConfiguracion::mdlObtener("porcentaje_igv", "18.00");
        if ($igv <= 0 || $igv > 100) {
            $igv = 18.00;
        }

        return [
            "tipos_comprobante" => self::TIPOS_COMPROBANTE,
            "formas_pago" => self::FORMAS_PAGO,
            "metodos_pago_compra" => self::METODOS_PAGO_COMPRA,
            "estados" => ModeloCompras::mdlEstados(),
            "porcentaje_igv" => $igv,
            "resumen" => ModeloCompras::mdlResumen(),
        ];
    }

    /*---------------------------------------------
    PAGO DE COMPRA A CREDITO (cuentas por pagar)
    ---------------------------------------------*/
    static public function ctrPagar($id, $datos, $idUsuario)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Compra no valida."];
        }

        $fecha = soloFecha($datos["fecha"] ?? "", date("Y-m-d"));
        if ($fecha === "") {
            return ["ok" => false, "msg" => "Indica la fecha del pago.",
                    "errores" => ["fecha" => "Fecha no valida."]];
        }

        $monto = soloNumero($datos["monto"] ?? 0, -1);
        if ($monto <= 0) {
            return ["ok" => false, "msg" => "El monto debe ser mayor a cero.",
                    "errores" => ["monto" => "Monto no valido."]];
        }

        $metodo = strtoupper(trim((string)($datos["metodo"] ?? "EFECTIVO")));
        if (!in_array($metodo, self::METODOS_PAGO_COMPRA, true)) {
            $metodo = "EFECTIVO";
        }

        $referencia = limpiarTexto($datos["referencia"] ?? "", 60);

        $resultado = ModeloCompras::mdlRegistrarPago($id, $fecha, $monto, $metodo, $referencia, $idUsuario);
        if (!$resultado["ok"]) {
            return $resultado;
        }

        auditar("COMPRA_PAGO", "compra_pagos", (int)$resultado["id"], [
            "id_compra" => $id,
            "monto" => round($monto, 2),
            "metodo" => $metodo,
            "saldo" => $resultado["saldo"],
        ]);

        return [
            "ok" => true,
            "msg" => "Pago registrado. Saldo pendiente: S/ "
                . number_format((float)$resultado["saldo"], 2, ".", "") . ".",
            "saldo" => $resultado["saldo"],
            "pagos" => ModeloCompras::mdlPagos($id),
        ];
    }

    /*---------------------------------------------
    CREAR / EDITAR
    ---------------------------------------------*/
    static public function ctrCrear($datos, $idUsuario)
    {
        /* Idempotencia: si la misma peticion se repite (doble clic, reintento
           tras perder la respuesta) se devuelve la compra ya creada en lugar
           de crear otra. Sin esto, una compra duplicada suma el stock dos
           veces al confirmarse. */
        $token = limpiarTexto($datos["token"] ?? "", 64);
        if ($token !== "" && isset($_SESSION["compras_tokens"][$token])) {
            $previo = $_SESSION["compras_tokens"][$token];
            return [
                "ok" => true,
                "id" => (int)$previo["id"],
                "msg" => "Compra guardada como borrador.",
                "totales" => $previo["totales"],
                "duplicado" => true,
            ];
        }

        $validacion = self::ctrValidar($datos, 0);
        if (!$validacion["ok"]) {
            return $validacion;
        }

        $resultado = ModeloCompras::mdlGuardar($validacion["compra"], $validacion["detalle"], $idUsuario);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo guardar la compra."];
        }

        if ($token !== "") {
            if (!isset($_SESSION["compras_tokens"]) || !is_array($_SESSION["compras_tokens"])) {
                $_SESSION["compras_tokens"] = [];
            }
            $_SESSION["compras_tokens"][$token] = [
                "id" => (int)$resultado["id"],
                "totales" => $validacion["totales"],
            ];
            $_SESSION["compras_tokens"] = array_slice($_SESSION["compras_tokens"], -20, null, true);
        }

        auditar("COMPRA_CREAR", "compras", $resultado["id"], [
            "total" => $validacion["compra"]["total"],
            "proveedor" => $validacion["compra"]["id_proveedor"],
        ]);

        return [
            "ok" => true,
            "id" => $resultado["id"],
            "msg" => "Compra guardada como borrador.",
            "totales" => $validacion["totales"],
        ];
    }

    static public function ctrEditar($datos, $idUsuario)
    {
        $id = (int)($datos["id"] ?? 0);
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Compra no valida.", "errores" => ["id" => "Identificador invalido."]];
        }

        $validacion = self::ctrValidar($datos, $id);
        if (!$validacion["ok"]) {
            return $validacion;
        }

        $validacion["compra"]["id"] = $id;
        $resultado = ModeloCompras::mdlGuardar($validacion["compra"], $validacion["detalle"], $idUsuario);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo actualizar la compra."];
        }

        auditar("COMPRA_EDITAR", "compras", $id, ["total" => $validacion["compra"]["total"]]);

        return [
            "ok" => true,
            "id" => $id,
            "msg" => "Compra actualizada.",
            "totales" => $validacion["totales"],
        ];
    }

    /*---------------------------------------------
    CONFIRMAR (incrementa inventario + kardex)
    ---------------------------------------------*/
    static public function ctrRegistrar($id, $idUsuario)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Compra no valida."];
        }

        $compra = ModeloCompras::mdlObtener($id);
        if (!$compra) {
            return ["ok" => false, "msg" => "La compra indicada no existe."];
        }
        if (!$compra["detalle"]) {
            return ["ok" => false, "msg" => "La compra no tiene productos, no puede confirmarse."];
        }
        if ($compra["estado"] === "REGISTRADA") {
            return ["ok" => false, "duplicado" => true,
                    "msg" => "La compra ya fue registrada anteriormente (duplicado evitado)."];
        }
        if ($compra["estado"] !== "BORRADOR") {
            return ["ok" => false, "msg" => "Solo se pueden registrar compras en estado BORRADOR."];
        }

        $resultado = ModeloCompras::mdlRegistrar($id, $idUsuario);
        if (!$resultado["ok"]) {
            return $resultado;
        }

        auditar("COMPRA_REGISTRAR", "compras", $id, ["total" => (float)$compra["total"]]);

        return [
            "ok" => true,
            "id" => $id,
            "msg" => "Compra registrada. Inventario actualizado.",
        ];
    }

    /*---------------------------------------------
    ANULAR (reversa inventario, conserva historial)
    ---------------------------------------------*/
    static public function ctrAnular($id, $motivo, $idUsuario)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Compra no valida."];
        }

        $motivo = limpiarTexto($motivo, 255);
        if (mb_strlen($motivo) < 5) {
            return ["ok" => false, "msg" => "Indica el motivo de la anulacion (minimo 5 caracteres).",
                    "errores" => ["motivo" => "Motivo demasiado corto."]];
        }

        $resultado = ModeloCompras::mdlAnular($id, $motivo, $idUsuario);
        if (!$resultado["ok"]) {
            return $resultado;
        }

        auditar("COMPRA_ANULAR", "compras", $id, ["motivo" => $motivo]);

        return [
            "ok" => true,
            "id" => $id,
            "msg" => "Compra anulada y stock revertido.",
        ];
    }

    /*---------------------------------------------
    ELIMINAR BORRADOR
    ---------------------------------------------*/
    static public function ctrEliminar($id, $idUsuario)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Compra no valida."];
        }

        $resultado = ModeloCompras::mdlEliminar($id);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo eliminar la compra."];
        }

        auditar("COMPRA_ELIMINAR", "compras", $id, ["usuario" => $idUsuario]);
        return ["ok" => true, "msg" => "Borrador eliminado."];
    }

    /*---------------------------------------------
    VALIDACION COMUN (servidor)
    ---------------------------------------------*/
    private static function ctrValidar($datos, $idCompra)
    {
        $errores = [];

        /* --- proveedor --- */
        $idProveedor = (int)($datos["id_proveedor"] ?? 0);
        if ($idProveedor <= 0) {
            $errores["id_proveedor"] = "Selecciona un proveedor.";
        } else {
            $proveedor = ModeloProveedores::mdlObtener($idProveedor);
            if (!$proveedor) {
                $errores["id_proveedor"] = "El proveedor seleccionado no existe.";
            } elseif ((int)$proveedor["estado"] !== 1) {
                $errores["id_proveedor"] = "El proveedor seleccionado esta inactivo.";
            }
        }

        /* --- tipo de comprobante --- */
        $tipo = strtoupper(trim((string)($datos["tipo_comprobante"] ?? "")));
        if (!in_array($tipo, self::TIPOS_COMPROBANTE, true)) {
            $errores["tipo_comprobante"] = "Tipo de documento no valido.";
        }

        /* --- numero de comprobante --- */
        $numero = limpiarTexto($datos["numero_comprobante"] ?? "", 20);
        if ($numero !== "") {
            if (strlen($numero) < 3) {
                $errores["numero_comprobante"] = "El numero de documento es demasiado corto.";
            } elseif ($idProveedor > 0 && ModeloCompras::mdlExisteNumero($idProveedor, $tipo, $numero, $idCompra)) {
                $errores["numero_comprobante"] = "Ese numero ya fue registrado para este proveedor.";
            }
        }

        /* --- fecha --- */
        $fecha = self::ctrFechaValida($datos["fecha"] ?? "");
        if ($fecha === "") {
            $errores["fecha"] = "Indica la fecha de la compra.";
        } elseif ($fecha > date("Y-m-d", strtotime("+1 day"))) {
            $errores["fecha"] = "La fecha no puede ser futura.";
        } elseif ($fecha < "2015-01-01") {
            $errores["fecha"] = "La fecha no es valida.";
        }

        /* --- forma de pago --- */
        $formaPago = strtoupper(trim((string)($datos["forma_pago"] ?? "CONTADO")));
        if (!in_array($formaPago, self::FORMAS_PAGO, true)) {
            $formaPago = "CONTADO";
        }

        /* --- observaciones --- */
        $observaciones = limpiarTexto($datos["observaciones"] ?? "", 255);

        /* --- detalle --- */
        $lineas = $datos["detalle"] ?? null;
        if (is_string($lineas)) {
            $lineas = json_decode($lineas, true);
        }
        if (!is_array($lineas) || !count($lineas)) {
            $errores["detalle"] = "Agrega al menos un producto a la compra.";
            $lineas = [];
        } elseif (count($lineas) > self::MAX_LINEAS) {
            $errores["detalle"] = "La compra supera el maximo de " . self::MAX_LINEAS . " lineas.";
            $lineas = [];
        }

        $detalle = [];
        $totales = ["total" => 0, "base" => 0, "igv" => 0, "items" => 0];

        if (count($lineas)) {
            /* Carga los productos referenciados en una sola consulta */
            $ids = [];
            foreach ($lineas as $linea) {
                $ids[] = (int)($linea["id_producto"] ?? 0);
            }
            $productos = [];
            foreach (ModeloCompras::mdlObtenerProductos($ids) as $producto) {
                $productos[(int)$producto["id"]] = $producto;
            }

            $vistos = [];
            $erroresLineas = [];

            foreach ($lineas as $i => $linea) {
                $idProducto = (int)($linea["id_producto"] ?? 0);
                $etiqueta = "linea " . ($i + 1);

                if ($idProducto <= 0 || !isset($productos[$idProducto])) {
                    $erroresLineas[$etiqueta] = "Producto no valido.";
                    continue;
                }

                /* Unidad de compra: opcionalmente la linea trae presentacion
                   (PAQUETE, etc.); la cantidad y el costo se capturan en esa
                   unidad y el stock se convierte a unidades base. */
                $idPresentacion = (int)($linea["id_presentacion"] ?? 0);
                $presentacion = null;
                $factor = 1.0;
                if ($idPresentacion > 0) {
                    $presentacion = ModeloProductos::mdlObtenerPresentacion($idPresentacion, $idProducto);
                    if (!$presentacion) {
                        $erroresLineas[$etiqueta] = "La presentacion indicada ya no existe.";
                        continue;
                    }
                    $factor = (float)$presentacion["factor"];
                    if ($factor <= 0) {
                        $erroresLineas[$etiqueta] = "La presentacion tiene un factor invalido.";
                        continue;
                    }
                    $idPresentacion = (int)$presentacion["id"];
                } else {
                    $idPresentacion = null;
                }

                $claveLinea = $idProducto . "|" . ($idPresentacion ?? 0);
                if (isset($vistos[$claveLinea])) {
                    $erroresLineas[$etiqueta] = "Producto repetido (" . $productos[$idProducto]["nombre"] . ").";
                    continue;
                }
                $vistos[$claveLinea] = true;

                $cantidad = soloNumero($linea["cantidad"] ?? 0, -1);
                $costo = soloNumero($linea["costo_unitario"] ?? 0, -1);
                $descuento = soloNumero($linea["descuento"] ?? 0, -1);

                if ($cantidad <= 0) {
                    $erroresLineas[$etiqueta] = "La cantidad debe ser mayor a cero.";
                    continue;
                }
                if ($cantidad > 99999) {
                    $erroresLineas[$etiqueta] = "La cantidad es demasiado alta.";
                    continue;
                }
                if ($costo < 0 || $costo > 999999) {
                    $erroresLineas[$etiqueta] = "Costo unitario no valido.";
                    continue;
                }
                if ($descuento < 0) {
                    $erroresLineas[$etiqueta] = "El descuento no puede ser negativo.";
                    continue;
                }

                $bruto = round($cantidad * $costo, 2);
                if ($descuento > $bruto) {
                    $erroresLineas[$etiqueta] = "El descuento supera el importe de la linea.";
                    continue;
                }

                /* Desglose por linea (el costo de compra incluye IGV):
                   valor_unitario sin IGV, base imponible, IGV y total.
                   La matematica es igual con presentacion: cantidad y costo
                   estan en la misma unidad capturada. */
                $calculo = desglosarLinea($cantidad, $costo, $descuento);

                $detalle[] = [
                    "id_producto" => $idProducto,
                    "producto_nombre" => mb_substr($productos[$idProducto]["nombre"], 0, 150),
                    "id_presentacion" => $idPresentacion,
                    "presentacion_nombre" => $presentacion
                        ? mb_substr($presentacion["nombre"], 0, 30) : null,
                    "factor" => $idPresentacion ? round($factor, 3) : null,
                    "cantidad" => round($cantidad, 3),
                    "costo_unitario" => round($costo, 4),
                    "valor_unitario" => $calculo["valor_unitario"],
                    "descuento" => $calculo["descuento"],
                    "igv" => $calculo["igv"],
                    "subtotal" => $calculo["total"],
                ];

                $totales["total"] = round($totales["total"] + $calculo["total"], 2);
                $totales["base"] = round($totales["base"] + $calculo["subtotal"], 2);
                $totales["igv"] = round($totales["igv"] + $calculo["igv"], 2);
                $totales["items"]++;
            }

            if ($erroresLineas) {
                $errores["detalle"] = $erroresLineas;
            }
        }

        if ($errores) {
            return ["ok" => false, "msg" => "Revisa los datos de la compra.",
                    "errores" => $errores];
        }

        /* Precios con IGV incluido: el total es la suma de las lineas y el
           IGV se obtiene del desglose de cada linea. */
        $total = $totales["total"];
        $igvPorcentaje = (float)ModeloConfiguracion::mdlObtener("porcentaje_igv", "18.00");
        if ($igvPorcentaje <= 0 || $igvPorcentaje > 100) {
            $igvPorcentaje = 18.00;
        }
        $subtotal = $totales["base"];
        $igv = $totales["igv"];

        $totales["subtotal"] = $subtotal;
        $totales["igv"] = $igv;
        $totales["porcentaje_igv"] = $igvPorcentaje;

        return [
            "ok" => true,
            "errores" => [],
            "totales" => $totales,
            "compra" => [
                "id" => (int)$idCompra,
                "id_proveedor" => $idProveedor,
                "tipo_comprobante" => $tipo,
                "numero_comprobante" => $numero,
                "fecha" => $fecha,
                "subtotal" => $subtotal,
                "igv" => $igv,
                "total" => $total,
                "forma_pago" => $formaPago,
                "observaciones" => $observaciones,
            ],
            "detalle" => $detalle,
        ];
    }

    /*---------------------------------------------
    FECHA
    ---------------------------------------------*/
    public static function ctrFechaValida($valor)
    {
        $valor = trim((string)$valor);
        if ($valor === "") {
            return "";
        }
        $fecha = DateTime::createFromFormat("Y-m-d", $valor);
        if (!$fecha || $fecha->format("Y-m-d") !== $valor) {
            return "";
        }
        return $valor;
    }
}
