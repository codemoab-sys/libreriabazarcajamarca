<?php

require_once __DIR__ . "/../modelo/pos.modelo.php";
require_once __DIR__ . "/../modelo/imagenes.modelo.php";
require_once __DIR__ . "/../modelo/clientes.modelo.php";
require_once __DIR__ . "/../modelo/configuracion.modelo.php";
require_once __DIR__ . "/../modelo/comprobantes.modelo.php";
require_once __DIR__ . "/productos.controlador.php";

/*=============================================
CONTROLADOR POS (VENTAS)
=============================================*/

class ControladorPOS
{
    const MAX_LINEAS = 100;
    const MAX_PAGOS = 10;

    /*---------------------------------------------
    PERMISO PARA MODIFICAR EL PRECIO EN EL POS

    El precio base de una venta es SIEMPRE el del catalogo. El punto de
    venta permite editarlo (ofertas de mostrador), pero solo los perfiles
    autorizados y nunca por debajo del costo del producto.
    Los perfiles se configuran en `pos_precio_editar_roles`.
    ---------------------------------------------*/
    static public function ctrPuedeEditarPrecio()
    {
        $roles = trim((string)ModeloConfiguracion::mdlObtener(
            "pos_precio_editar_roles",
            "SuperAdministrador,Administrador"
        ));
        if ($roles === "") {
            $roles = "SuperAdministrador,Administrador";
        }
        $lista = array_values(array_filter(array_map("trim", explode(",", $roles))));
        if (!count($lista)) {
            return false;
        }
        return tiene_acceso($lista);
    }

    /*---------------------------------------------
    DATOS DE APOYO PARA LA VISTA
    ---------------------------------------------*/
    static public function ctrMetadatos()
    {
        $caja = ModeloPOS::mdlCajaAbierta();
        $cliente = ModeloPOS::mdlClienteDefecto();

        $categorias = [];
        foreach (ModeloCategorias::mdlListar(true) as $categoria) {
            $categorias[] = [
                "id" => (int)$categoria["id"],
                "nombre" => $categoria["nombre"],
            ];
        }

        return [
            "metodos_pago" => ModeloPOS::mdlMetodosPago(),
            "cliente_defecto" => $cliente,
            "caja_abierta" => $caja ? (int)$caja["id"] : 0,
            "resumen" => ModeloPOS::mdlResumen(),
            "puede_editar_precio" => self::ctrPuedeEditarPrecio(),
            "categorias" => $categorias,
        ];
    }

    /*---------------------------------------------
    ALTA RAPIDA DE PRODUCTO DESDE EL POS

    Reutiliza el alta del catalogo (el codigo interno se genera
    automaticamente en el servidor y nunca lo elige el usuario).
    ---------------------------------------------*/
    static public function ctrCrearProducto($datos)
    {
        return ControladorProductos::ctrCrear($datos, $_FILES["imagen"] ?? null);
    }

    /*---------------------------------------------
    BUSQUEDA DE PRODUCTOS
    ---------------------------------------------*/
    static public function ctrBuscarProductos($busqueda, $limite = 20)
    {
        $productos = ModeloPOS::mdlBuscarProductos($busqueda, $limite);

        foreach ($productos as $i => $producto) {
            $productos[$i]["imagen_full"] = $producto["imagen"] ?: "";
            $productos[$i]["imagen_mini"] = $producto["imagen"]
                ? ModeloImagenes::mdlThumb($producto["imagen"]) : "";
        }

        return $productos;
    }

    /*---------------------------------------------
    LISTADOS
    ---------------------------------------------*/
    static public function ctrListarVentas($filtros = [])
    {
        return ModeloPOS::mdlListarVentas([
            "busqueda" => limpiarTexto($filtros["busqueda"] ?? "", 60),
            "estado" => strtoupper(trim((string)($filtros["estado"] ?? ""))),
            "tipo_comprobante" => strtoupper(trim((string)($filtros["tipo_comprobante"] ?? ""))),
            "fecha_desde" => soloFecha($filtros["fecha_desde"] ?? ""),
            "fecha_hasta" => soloFecha($filtros["fecha_hasta"] ?? ""),
            "pagina" => max(1, (int)($filtros["pagina"] ?? 1)),
            "porPagina" => max(1, min(100, (int)($filtros["porPagina"] ?? 15))),
        ]);
    }

    static public function ctrObtenerVenta($id)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Venta no valida."];
        }

        $venta = ModeloPOS::mdlObtenerVenta($id);
        if (!$venta) {
            return ["ok" => false, "msg" => "La venta solicitada no existe."];
        }

        $venta["anulable"] = ($venta["estado"] === "CONFIRMADA");
        return ["ok" => true, "venta" => $venta];
    }

    /*---------------------------------------------
    REGISTRAR VENTA
    ---------------------------------------------*/
    static public function ctrRegistrar($datos, $idUsuario)
    {
        /* Proteccion contra doble envio (retry / doble clic) */
        $nonce = limpiarTexto($datos["nonce"] ?? "", 64);
        if ($nonce !== "" && isset($_SESSION["ventas_nonces"][$nonce])) {
            return $_SESSION["ventas_nonces"][$nonce];
        }

        $errores = [];
        $tipoComprobante = strtoupper(trim((string)($datos["comprobante"] ?? "")));
        if (!in_array($tipoComprobante, ["NOTA", "BOLETA", "FACTURA"], true)) {
            $errores["comprobante"] = "Selecciona Nota de venta, Boleta o Factura.";
        }

        /* --- cliente --- */
        $idCliente = (int)($datos["id_cliente"] ?? 0);
        if ($idCliente <= 0) {
            $errores["id_cliente"] = "Selecciona el cliente.";
        } else {
            $cliente = ModeloClientes::mdlObtener($idCliente);
            if (!$cliente) {
                $errores["id_cliente"] = "El cliente seleccionado no existe.";
            } elseif ((int)$cliente["estado"] !== 1) {
                $errores["id_cliente"] = "El cliente seleccionado esta inactivo.";
            }
        }

        /* --- detalle --- */
        $lineas = $datos["detalle"] ?? null;
        if (is_string($lineas)) {
            $lineas = json_decode($lineas, true);
        }
        if (!is_array($lineas) || !count($lineas)) {
            $errores["detalle"] = "Agrega al menos un producto.";
            $lineas = [];
        } elseif (count($lineas) > self::MAX_LINEAS) {
            $errores["detalle"] = "La venta supera el maximo de " . self::MAX_LINEAS . " productos.";
            $lineas = [];
        }

        $detalle = [];
        $vistos = [];

        foreach ($lineas as $i => $linea) {
            $idProducto = (int)($linea["id_producto"] ?? 0);
            $etiqueta = "linea " . ($i + 1);

            if ($idProducto <= 0) {
                $errores["detalle_" . $etiqueta] = "Producto no valido.";
                continue;
            }
            /* Presentacion opcional: el mismo producto puede venderse en
               varias presentaciones (cada una es una linea distinta). */
            $idPresentacion = (int)($linea["id_presentacion"] ?? 0);
            $claveLinea = $idProducto . "|" . $idPresentacion;
            if (isset($vistos[$claveLinea])) {
                $errores["detalle_" . $etiqueta] = "Producto repetido, junta las cantidades.";
                continue;
            }

            if (!is_numeric($linea["cantidad"] ?? "")) {
                $errores["detalle_" . $etiqueta] = "Cantidad no valida.";
                continue;
            }
            $cantidad = (float)$linea["cantidad"];
            if ($cantidad <= 0) {
                $errores["detalle_" . $etiqueta] = "La cantidad debe ser mayor a cero.";
                continue;
            }
            if ($cantidad > 99999) {
                $errores["detalle_" . $etiqueta] = "La cantidad es demasiado alta.";
                continue;
            }

            if (!is_numeric($linea["precio"] ?? "") || !is_finite((float)$linea["precio"])) {
                $errores["detalle_" . $etiqueta] = "Precio no valido.";
                continue;
            }
            $precio = round((float)$linea["precio"], 2);
            if ($precio <= 0) {
                $errores["detalle_" . $etiqueta] = "El precio debe ser mayor a cero.";
                continue;
            }
            if ($precio > 999999) {
                $errores["detalle_" . $etiqueta] = "El precio es demasiado alto.";
                continue;
            }

            $descuento = 0;
            if (isset($linea["descuento"]) && $linea["descuento"] !== "") {
                if (!is_numeric($linea["descuento"])) {
                    $errores["detalle_" . $etiqueta] = "Descuento no valido.";
                    continue;
                }
                $descuento = (float)$linea["descuento"];
                if ($descuento < 0) {
                    $errores["detalle_" . $etiqueta] = "El descuento no puede ser negativo.";
                    continue;
                }
            }

            $vistos[$claveLinea] = true;
            $detalle[] = [
                "id_producto" => $idProducto,
                "id_presentacion" => $idPresentacion > 0 ? $idPresentacion : null,
                "cantidad" => round($cantidad, 3),
                "precio" => round($precio, 2),
                "descuento" => round($descuento, 2),
            ];
        }

        /* --- pagos --- */
        $pagosRaw = $datos["pagos"] ?? null;
        if (is_string($pagosRaw)) {
            $pagosRaw = json_decode($pagosRaw, true);
        }
        if (!is_array($pagosRaw) || !count($pagosRaw)) {
            $errores["pagos"] = "Indica el metodo de pago.";
            $pagosRaw = [];
        } elseif (count($pagosRaw) > self::MAX_PAGOS) {
            $errores["pagos"] = "Demasiados pagos en una sola venta.";
            $pagosRaw = [];
        }

        $pagos = [];
        foreach ($pagosRaw as $i => $pago) {
            $idMetodo = (int)($pago["id_metodo_pago"] ?? 0);
            $etiqueta = "pago " . ($i + 1);

            if ($idMetodo <= 0) {
                $errores["pagos"] = "Metodo de pago no valido (" . $etiqueta . ").";
                continue;
            }
            if (!is_numeric($pago["monto"] ?? "")) {
                $errores["pagos"] = "Monto no valido (" . $etiqueta . ").";
                continue;
            }
            $monto = (float)$pago["monto"];
            if ($monto <= 0) {
                $errores["pagos"] = "Cada pago debe ser mayor a cero (" . $etiqueta . ").";
                continue;
            }
            if ($monto > 999999) {
                $errores["pagos"] = "Monto demasiado alto (" . $etiqueta . ").";
                continue;
            }

            $pagos[] = [
                "id_metodo_pago" => $idMetodo,
                "monto" => round($monto, 2),
                "referencia" => limpiarTexto($pago["referencia"] ?? "", 60),
            ];
        }

        /* --- observacion --- */
        $observacion = limpiarTexto($datos["observacion"] ?? "", 255);

        if ($errores) {
            return ["ok" => false, "msg" => "Revisa los datos de la venta.", "errores" => $errores];
        }

        $resultado = ModeloPOS::mdlRegistrarVenta([
            "id_cliente" => $idCliente,
            "id_usuario" => (int)$idUsuario,
            "tipo_comprobante" => $tipoComprobante,
            "detalle" => $detalle,
            "pagos" => $pagos,
            "observacion" => $observacion,
            "permitir_precio_editado" => self::ctrPuedeEditarPrecio(),
            "precio_minimo_costo" => ModeloConfiguracion::mdlObtener("pos_precio_minimo_costo", "1") === "1",
        ]);

        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo registrar la venta."];
        }

        $respuesta = [
            "ok" => true,
            "id" => $resultado["id"],
            "codigo" => $resultado["codigo"],
            "tipo_comprobante" => $tipoComprobante,
            "msg" => "Venta " . $resultado["codigo"] . " registrada correctamente.",
            "totales" => $resultado["totales"],
            "total_pagado" => $resultado["total_pagado"],
            "vuelto" => $resultado["vuelto"],
            "precios_modificados" => $resultado["precios_modificados"] ?? [],
        ];

        if ($nonce !== "") {
            if (!isset($_SESSION["ventas_nonces"]) || !is_array($_SESSION["ventas_nonces"])) {
                $_SESSION["ventas_nonces"] = [];
            }
            $_SESSION["ventas_nonces"][$nonce] = $respuesta;
            $_SESSION["ventas_nonces"] = array_slice($_SESSION["ventas_nonces"], -20, null, true);
        }

        auditar("VENTA_REGISTRAR", "ventas", $resultado["id"], [
            "codigo" => $resultado["codigo"],
            "tipo_comprobante" => $tipoComprobante,
            "total" => $resultado["totales"]["total"],
            "pagos" => count($pagos),
            "precios_modificados" => $resultado["precios_modificados"] ?? [],
        ]);

        return $respuesta;
    }

    /*---------------------------------------------
    ANULAR VENTA
    ---------------------------------------------*/
    static public function ctrAnular($id, $motivo, $idUsuario)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Venta no valida."];
        }

        $motivo = limpiarTexto($motivo, 255);
        if (mb_strlen($motivo) < 5) {
            return ["ok" => false, "msg" => "Indica el motivo de la anulacion (minimo 5 caracteres).",
                    "errores" => ["motivo" => "Motivo demasiado corto."]];
        }

        $resultado = ModeloPOS::mdlAnularVenta($id, $motivo, $idUsuario);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo anular la venta."];
        }

        auditar("VENTA_ANULAR", "ventas", $id, [
            "codigo" => $resultado["codigo"],
            "motivo" => $motivo,
        ]);

        return [
            "ok" => true,
            "id" => $id,
            "msg" => "Venta " . $resultado["codigo"] . " anulada. Inventario revertido.",
        ];
    }

    /*---------------------------------------------
    TICKET INTERNO
    ---------------------------------------------*/
    static public function ctrTicket($id)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Ticket no valido."];
        }

        $venta = ModeloPOS::mdlObtenerVenta($id);
        if (!$venta || !$venta["ticket"]) {
            return ["ok" => false, "msg" => "El ticket solicitado no existe."];
        }

        $venta["comprobante"] = ModeloComprobantes::mdlMostrarPorVenta($id);
        if (!$venta["comprobante"] && ($venta["tipo_comprobante"] ?? "NOTA") === "NOTA") {
            $venta["ticket"]["token_compartir"] = ModeloPOS::mdlAsegurarTokenCompartirTicket($id);
        }

        $empresa = [
            "razon_social" => ModeloConfiguracion::mdlObtener("empresa_razon_social", "LIBRERIA BAZAR CAJAMARCA E.I.R.L."),
            "domicilio" => ModeloConfiguracion::mdlObtener("empresa_domicilio_fiscal", ""),
            "telefono" => ModeloConfiguracion::mdlObtener("empresa_telefono", ""),
            "email" => ModeloConfiguracion::mdlObtener("empresa_email", ""),
            "ruc" => ModeloConfiguracion::mdlObtener("empresa_ruc", ""),
        ];

        return ["ok" => true, "venta" => $venta, "empresa" => $empresa];
    }

    /*---------------------------------------------
    REGISTRAR IMPRESION DEL TICKET
    El ticket interno lleva su propia numeracion (serie T) y su
    historial de impresiones: puede reimprimirse las veces que
    haga falta, dejando constancia.
    ---------------------------------------------*/
    static public function ctrImprimirTicket($id)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Ticket no valido."];
        }

        $venta = ModeloPOS::mdlObtenerVenta($id);
        if (!$venta || !$venta["ticket"]) {
            return ["ok" => false, "msg" => "El ticket solicitado no existe."];
        }

        if (!ModeloPOS::mdlRegistrarImpresion($id)) {
            return ["ok" => false, "msg" => "No se pudo registrar la impresion del ticket."];
        }

        auditar("TICKET_IMPRIMIR", "tickets", $id, [
            "codigo" => $venta["codigo"],
            "impresiones" => (int)$venta["ticket"]["impresiones"] + 1,
        ]);

        return ["ok" => true, "id" => $id, "msg" => "Impresion registrada."];
    }
}
