<?php
/*=============================================
PRUEBA: CUENTAS POR PAGAR (compras a credito)

Compra a credito de 10 unidades x S/1.18 = S/11.80:
  - saldo inicial 11.80
  - pago parcial 5.00 -> saldo 6.80 (aparece en el reporte)
  - pago de 100 rechazado (supera el saldo)
  - pago final 6.80 -> saldo 0 (sale del reporte)
  - anulacion -> se eliminan los pagos y revierte stock

Crea y borra SOLO lo que esta prueba toca.

Uso:  php pruebas/prueba_cuentas_pagar.php
=============================================*/

session_start();
$_SESSION["id"] = 1;
$_SESSION["iniciarSesion"] = "ok";

require __DIR__ . "/../modelo/config.php";
require __DIR__ . "/../modelo/util.php";
require __DIR__ . "/../modelo/conexion.php";
require __DIR__ . "/../modelo/productos.modelo.php";
require __DIR__ . "/../modelo/compras.modelo.php";
require __DIR__ . "/../modelo/reportes.modelo.php";
require __DIR__ . "/../controladores/compras.controlador.php";

$fallos = 0;

function ok($cond, $msg)
{
    global $fallos;
    echo ($cond ? "[OK]   " : "[FALLO]") . " " . $msg . "\n";
    if (!$cond) {
        $fallos++;
    }
}

$db = Conexion::conectar();
$productoId = 0;
$compraId = 0;
$proveedorId = 0;

try {
    /* Proveedor propio: el reporte agrega por proveedor, asi que uno
       propio evita mezclarse con compras reales pendientes */
    $db->prepare(
        "INSERT INTO proveedores (razon_social, nombre_comercial, tipo_documento,
                                  numero_documento, direccion, estado)
         VALUES ('PROVEEDOR PRUEBA CPP', 'PRUEBA CPP', '6', 'PRUEBACPP01', '', 1)"
    )->execute();
    $proveedorId = (int)$db->lastInsertId();
    ok($proveedorId > 0, "Proveedor de prueba creado (id $proveedorId)");
    $proveedor = ["id" => $proveedorId, "razon_social" => "PROVEEDOR PRUEBA CPP"];

    /* --- Producto de prueba --- */
    $codigo = "CP" . substr((string)time(), -6);
    $productoId = ModeloProductos::mdlCrear([
        "codigo" => $codigo, "codigo_barras" => "",
        "nombre" => "PRODUCTO PRUEBA CUENTAS POR PAGAR",
        "descripcion" => "prueba automatica", "id_categoria" => 0, "marca" => "",
        "unidad_medida" => "NIU", "precio_compra" => "1.18", "precio_venta" => "2.00",
        "stock" => 0, "stock_minimo" => "0", "tipo_igv" => 1,
        "codigo_producto_sunat" => "", "estado" => 1, "imagen" => "",
    ]);
    ok((bool)$productoId, "Producto de prueba creado (id $productoId)");

    /* --- Compra a CREDITO: 10 x 1.18 = 11.80 --- */
    $crear = ControladorCompras::ctrCrear([
        "id_proveedor" => (int)$proveedor["id"],
        "tipo_comprobante" => "OTRO",
        "numero_comprobante" => "",
        "fecha" => date("Y-m-d"),
        "forma_pago" => "CREDITO",
        "observaciones" => "prueba cuentas por pagar",
        "token" => "",
        "detalle" => json_encode([[
            "id_producto" => $productoId,
            "cantidad" => 10,
            "costo_unitario" => 1.18,
            "descuento" => 0,
        ]]),
    ], 1);
    ok(!empty($crear["ok"]), "Compra a credito creada");
    if (empty($crear["ok"])) {
        throw new Exception(json_encode($crear));
    }
    $compraId = (int)$crear["id"];
    ok(abs((float)$crear["totales"]["total"] - 11.80) < 0.005,
        "Total = 11.80 (real: {$crear["totales"]["total"]})");

    $registrar = ControladorCompras::ctrRegistrar($compraId, 1);
    ok(!empty($registrar["ok"]), "Compra registrada");

    $compra = ModeloCompras::mdlObtener($compraId);
    ok(abs(ModeloCompras::mdlSaldoCompra($compra) - 11.80) < 0.005,
        "Saldo inicial = 11.80 (real: " . ModeloCompras::mdlSaldoCompra($compra) . ")");
    ok(count(ModeloCompras::mdlPagos($compraId)) === 0, "Sin pagos todavia");

    /* --- Pago parcial 5.00 --- */
    $pago1 = ControladorCompras::ctrPagar($compraId, [
        "fecha" => date("Y-m-d"), "monto" => "5.00",
        "metodo" => "EFECTIVO", "referencia" => "",
    ], 1);
    ok(!empty($pago1["ok"]), "Pago parcial 5.00 registrado");
    ok(abs((float)$pago1["saldo"] - 6.80) < 0.005,
        "Saldo tras pago = 6.80 (real: {$pago1["saldo"]})");

    /* El proveedor aparece en el reporte de cuentas por pagar */
    $reporte = ModeloReportes::mdlCuentasPorPagar();
    $enReporte = false;
    foreach ($reporte as $fila) {
        if ($fila["proveedor"] === $proveedor["razon_social"]
            && abs((float)$fila["saldo"] - 6.80) < 0.005) {
            $enReporte = true;
        }
    }
    ok($enReporte, "Reporte cuentas por pagar incluye saldo 6.80");

    /* --- Pago que supera el saldo: rechazado --- */
    $pagoMal = ControladorCompras::ctrPagar($compraId, [
        "fecha" => date("Y-m-d"), "monto" => "100.00",
        "metodo" => "EFECTIVO", "referencia" => "",
    ], 1);
    ok(empty($pagoMal["ok"]), "Pago de 100 rechazado (supera saldo)");

    /* --- Pago final 6.80 -> saldo 0 --- */
    $pago2 = ControladorCompras::ctrPagar($compraId, [
        "fecha" => date("Y-m-d"), "monto" => "6.80",
        "metodo" => "TRANSFERENCIA", "referencia" => "OP-001",
    ], 1);
    ok(!empty($pago2["ok"]) && abs((float)$pago2["saldo"]) < 0.005,
        "Pago final deja saldo 0 (real: {$pago2["saldo"]})");
    ok(count(ModeloCompras::mdlPagos($compraId)) === 2, "2 pagos registrados");

    $reporte = ModeloReportes::mdlCuentasPorPagar();
    $enReporte = false;
    foreach ($reporte as $fila) {
        if ($fila["proveedor"] === $proveedor["razon_social"]) {
            $enReporte = true;
        }
    }
    ok(!$enReporte, "Proveedor ya NO aparece en cuentas por pagar");

    /* --- Reportes de compras: smoke --- */
    $porFecha = ModeloReportes::mdlComprasPorFecha([]);
    ok(is_array($porFecha) && count($porFecha) > 0, "Reporte compras por fecha ejecuta");
    $porProducto = ModeloReportes::mdlComprasPorProducto([]);
    $aparece = false;
    foreach ($porProducto as $fila) {
        if (strpos($fila["producto"], "CUENTAS POR PAGAR") !== false) {
            $aparece = true;
            ok(abs((float)$fila["unidades"] - 10.0) < 0.001,
                "Reporte por producto: 10 unid. base (real: {$fila["unidades"]})");
        }
    }
    ok($aparece, "Reporte compras por producto incluye la compra");

    /* --- Anulacion: limpia pagos y revierte stock --- */
    $anular = ControladorCompras::ctrAnular($compraId, "prueba cuentas por pagar", 1);
    ok(!empty($anular["ok"]), "Compra anulada");
    ok(count(ModeloCompras::mdlPagos($compraId)) === 0, "Pagos eliminados al anular");

    $p = ModeloProductos::mdlObtener($productoId);
    ok(abs((float)$p["stock"]) < 0.001, "Stock revertido a 0");
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
    $fallos++;
} finally {
    try {
        if ($compraId > 0) {
            $db->prepare("DELETE FROM compras WHERE id = :id")->execute([":id" => $compraId]);
        }
        if ($productoId > 0) {
            $db->prepare("DELETE FROM movimientos WHERE id_producto = :id")
               ->execute([":id" => $productoId]);
            $db->prepare("DELETE FROM producto_presentaciones WHERE id_producto = :id")
               ->execute([":id" => $productoId]);
            $db->prepare("DELETE FROM productos WHERE id = :id")
               ->execute([":id" => $productoId]);
        }
        if ($proveedorId > 0) {
            $db->prepare("DELETE FROM proveedores WHERE id = :id AND razon_social = 'PROVEEDOR PRUEBA CPP'")
               ->execute([":id" => $proveedorId]);
        }
        echo "\nLimpieza completada (producto, compra y proveedor de prueba borrados).\n";
    } catch (Exception $e) {
        echo "[ERROR] Limpieza: " . $e->getMessage() . "\n";
        $fallos++;
    }
}

echo "\n" . ($fallos === 0 ? "TODAS LAS PRUEBAS PASARON" : "$fallos PRUEBA(S) FALLARON") . "\n";
exit($fallos === 0 ? 0 : 1);
