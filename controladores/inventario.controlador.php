<?php

require_once __DIR__ . "/../modelo/inventario.modelo.php";
require_once __DIR__ . "/../modelo/categorias.modelo.php";

/*=============================================
CONTROLADOR DE INVENTARIO (KARDEX Y AJUSTES)
=============================================*/

class ControladorInventario
{
    /*---------------------------------------------
    KARDEX
    ---------------------------------------------*/
    static public function ctrKardex($filtros = [])
    {
        return ModeloInventario::mdlKardex([
            "id_producto" => (int)($filtros["id_producto"] ?? 0),
            "tipo" => (string)($filtros["tipo"] ?? ""),
            "busqueda" => limpiarTexto($filtros["busqueda"] ?? "", 60),
            "fecha_desde" => soloFecha($filtros["fecha_desde"] ?? ""),
            "fecha_hasta" => soloFecha($filtros["fecha_hasta"] ?? ""),
            "pagina" => max(1, (int)($filtros["pagina"] ?? 1)),
            "porPagina" => max(1, min(100, (int)($filtros["porPagina"] ?? 25))),
        ]);
    }

    /*---------------------------------------------
    EXISTENCIAS
    ---------------------------------------------*/
    static public function ctrExistencias($filtros = [])
    {
        $alerta = (string)($filtros["alerta"] ?? "");
        if (!in_array($alerta, ["", "bajo", "sin", "ok"], true)) {
            $alerta = "";
        }

        return ModeloInventario::mdlExistencias([
            "busqueda" => limpiarTexto($filtros["busqueda"] ?? "", 60),
            "id_categoria" => (int)($filtros["id_categoria"] ?? 0),
            "alerta" => $alerta,
            "pagina" => max(1, (int)($filtros["pagina"] ?? 1)),
            "porPagina" => max(1, min(100, (int)($filtros["porPagina"] ?? 25))),
        ]);
    }

    static public function ctrResumen()
    {
        return ModeloInventario::mdlResumen();
    }

    static public function ctrTipos()
    {
        return ["tipos" => ModeloInventario::mdlTipos()];
    }

    static public function ctrMovimientosProducto($idProducto)
    {
        $idProducto = (int)$idProducto;
        if ($idProducto <= 0) {
            return ["ok" => false, "msg" => "Producto no valido."];
        }

        $producto = ModeloInventario::mdlProducto($idProducto);
        if (!$producto) {
            return ["ok" => false, "msg" => "El producto indicado no existe."];
        }

        return [
            "ok" => true,
            "producto" => $producto,
            "movimientos" => ModeloInventario::mdlMovimientosProducto($idProducto),
        ];
    }

    /*---------------------------------------------
    AJUSTE MANUAL DE STOCK
    ---------------------------------------------*/
    static public function ctrAjustar($datos, $idUsuario)
    {
        $idProducto = (int)($datos["id_producto"] ?? 0);
        if ($idProducto <= 0) {
            return ["ok" => false, "msg" => "Selecciona el producto a ajustar.",
                    "errores" => ["id_producto" => "Producto no valido."]];
        }

        $delta = soloNumero($datos["cantidad"] ?? 0, 0);
        if (!is_numeric($datos["cantidad"] ?? "")) {
            return ["ok" => false, "msg" => "La cantidad del ajuste no es valida.",
                    "errores" => ["cantidad" => "Cantidad no valida."]];
        }
        if (abs($delta) < 0.001) {
            return ["ok" => false, "msg" => "El ajuste no puede ser cero.",
                    "errores" => ["cantidad" => "Indica una cantidad distinta de cero."]];
        }
        if (abs($delta) > 99999) {
            return ["ok" => false, "msg" => "La cantidad del ajuste es demasiado alta.",
                    "errores" => ["cantidad" => "Cantidad demasiado alta."]];
        }

        $motivo = limpiarTexto($datos["motivo"] ?? "", 255);
        if (mb_strlen($motivo) < 5) {
            return ["ok" => false, "msg" => "Indica el motivo del ajuste (minimo 5 caracteres).",
                    "errores" => ["motivo" => "Motivo demasiado corto."]];
        }

        $resultado = ModeloInventario::mdlAjustar($idProducto, round($delta, 3), $motivo, $idUsuario);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo registrar el ajuste."];
        }

        auditar("INVENTARIO_AJUSTE", "productos", $idProducto, [
            "delta" => round($delta, 3),
            "stock_anterior" => $resultado["stock_anterior"],
            "stock_posterior" => $resultado["stock_posterior"],
            "motivo" => $motivo,
        ]);

        return [
            "ok" => true,
            "msg" => "Ajuste registrado. Stock: "
                . rtrim(rtrim(number_format($resultado["stock_anterior"], 3, ".", ""), "0"), ".")
                . " → " . rtrim(rtrim(number_format($resultado["stock_posterior"], 3, ".", ""), "0"), "."),
            "stock_anterior" => $resultado["stock_anterior"],
            "stock_posterior" => $resultado["stock_posterior"],
        ];
    }
}
