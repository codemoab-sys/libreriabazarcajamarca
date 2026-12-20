<?php
/*=============================================
PRUEBA: COMPRA POR PRESENTACION (unidad de compra)

Compra 5 PAQUETE (factor 500) a S/ 12.60 c/u:
  - total S/ 63.00 (captura en unidades de compra)
  - stock entra +2500 unidades base
  - precio_compra = 0.0252 c/u con IGV
  - costo promedio = 0.0214 c/u sin IGV
  - anulacion revierte el stock completo

Crea y borra SOLO lo que esta prueba toca.

Uso:  php pruebas/prueba_compras_presentaciones.php
=============================================*/

session_start();
$_SESSION["id"] = 1;
$_SESSION["iniciarSesion"] = "ok";

require __DIR__ . "/../modelo/config.php";
require __DIR__ . "/../modelo/util.php";
require __DIR__ . "/../modelo/conexion.php";
require __DIR__ . "/../modelo/productos.modelo.php";
require __DIR__ . "/../modelo/proveedores.modelo.php";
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

try {
    /* --- 1. Proveedor existente (se usa uno real, no se toca) --- */
    $proveedor = $db->query("SELECT id FROM proveedores WHERE estado = 1 ORDER BY id ASC LIMIT 1")->fetch();
    ok($proveedor !== false, "Proveedor activo disponible (id " . ($proveedor["id"] ?? "-") . ")");
    if (!$proveedor) {
        throw new Exception("No hay proveedores activos.");
    }

    /* --- 2. Producto de prueba (stock 0) --- */
    $codigo = "PC" . substr((string)time(), -6);
    $productoId = ModeloProductos::mdlCrear([
        "codigo" => $codigo,
        "codigo_barras" => "",
        "nombre" => "PRODUCTO PRUEBA COMPRA PRESENTACION",
        "descripcion" => "prueba automatica",
        "id_categoria" => 0,
        "marca" => "",
        "unidad_medida" => "NIU",
        "precio_compra" => "0.00",
        "precio_venta" => "0.50",
        "stock" => 0,
        "stock_minimo" => "0",
        "tipo_igv" => 1,
        "codigo_producto_sunat" => "",
        "estado" => 1,
        "imagen" => "",
    ]);
    ok((bool)$productoId, "Producto de prueba creado (id $productoId)");

    /* --- 3. Presentacion PAQUETE x500 --- */
    ok(ModeloProductos::mdlGuardarPresentaciones($productoId, [
        ["nombre" => "PAQUETE", "factor" => 500, "precio_venta" => "14.00"],
    ]), "Presentacion PAQUETE (x500) guardada");
    $pres = ModeloProductos::mdlListarPresentaciones($productoId);
    $paquete = $pres[0] ?? null;
    ok($paquete !== null && (float)$paquete["factor"] === 500.0, "PAQUETE tiene factor 500");

    /* --- 4. Crear compra: 5 PAQUETE x S/ 12.60 (captura real) --- */
    $crear = ControladorCompras::ctrCrear([
        "id_proveedor" => (int)$proveedor["id"],
        "tipo_comprobante" => "OTRO",
        "numero_comprobante" => "",
        "fecha" => date("Y-m-d"),
        "forma_pago" => "CONTADO",
        "observaciones" => "prueba presentaciones",
        "token" => "",
        "detalle" => json_encode([[
            "id_producto" => $productoId,
            "id_presentacion" => (int)$paquete["id"],
            "cantidad" => 5,
            "costo_unitario" => 12.60,
            "descuento" => 0,
        ]]),
    ], 1);

    ok(!empty($crear["ok"]), "Compra borrador creada: " . ($crear["msg"] ?? json_encode($crear)));
    if (empty($crear["ok"])) {
        throw new Exception("ctrCrear fallo: " . json_encode($crear));
    }
    $compraId = (int)$crear["id"];
    ok(abs((float)$crear["totales"]["total"] - 63.00) < 0.005,
        "Total compra = 63.00 (real: " . $crear["totales"]["total"] . ")");

    /* --- 5. Registrar: stock en unidades base --- */
    $registrar = ControladorCompras::ctrRegistrar($compraId, 1);
    ok(!empty($registrar["ok"]), "Compra registrada: " . ($registrar["msg"] ?? ""));

    $p = ModeloProductos::mdlObtener($productoId);
    ok(abs((float)$p["stock"] - 2500.0) < 0.001,
        "Stock = 2500 unid. base (5 x 500) (real: {$p["stock"]})");
    ok(abs((float)$p["precio_compra"] - 0.0252) < 0.0001,
        "precio_compra = 0.0252 c/u con IGV (real: {$p["precio_compra"]})");
    ok(abs((float)$p["costo"] - 0.0214) < 0.0001,
        "costo promedio = 0.0214 c/u sin IGV (real: {$p["costo"]})");

    /* --- 6. Kardex en unidades base con detalle de presentacion --- */
    $stmt = $db->prepare(
        "SELECT cantidad, detalle FROM movimientos
         WHERE id_producto = :id AND tipo = 'ENTRADA_COMPRA' AND referencia_id = :ref"
    );
    $stmt->execute([":id" => $productoId, ":ref" => $compraId]);
    $mov = $stmt->fetch();
    ok($mov !== false && abs((float)$mov["cantidad"] - 2500.0) < 0.001,
        "Kardex +2500 unid. base (real: " . ($mov["cantidad"] ?? "-") . ")");
    ok($mov !== false && strpos($mov["detalle"], "PAQUETE") !== false,
        "Kardex detalle menciona PAQUETE");

    /* --- 7. Anulacion: revierte todo --- */
    $anular = ControladorCompras::ctrAnular($compraId, "prueba presentaciones", 1);
    ok(!empty($anular["ok"]), "Compra anulada: " . ($anular["msg"] ?? ""));

    $p = ModeloProductos::mdlObtener($productoId);
    ok(abs((float)$p["stock"] - 0.0) < 0.001, "Stock revertido a 0 (real: {$p["stock"]})");
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
    $fallos++;
} finally {
    /* --- LIMPIEZA: solo lo que esta prueba creo --- */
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
        echo "\nLimpieza completada (producto y compra de prueba borrados).\n";
    } catch (Exception $e) {
        echo "[ERROR] Limpieza: " . $e->getMessage() . "\n";
        $fallos++;
    }
}

echo "\n" . ($fallos === 0 ? "TODAS LAS PRUEBAS PASARON" : "$fallos PRUEBA(S) FALLARON") . "\n";
exit($fallos === 0 ? 0 : 1);
