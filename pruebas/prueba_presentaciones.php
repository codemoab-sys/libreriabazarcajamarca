<?php
/*=============================================
PRUEBA: PRESENTACIONES POR PRODUCTO (POS)

Crea UN producto de prueba con presentaciones, registra
una venta (2 millares + 5 unidades base), verifica que el
stock baje en unidades base, anula la venta y verifica la
reversa. Al final borra SOLO lo que esta prueba creo.

Uso:  php pruebas/prueba_presentaciones.php
Segura: no toca datos ajenos. No usar pruebas_integracion.php
contra la BD real (ese si borra todo).
=============================================*/

require __DIR__ . "/../modelo/config.php";
require __DIR__ . "/../modelo/util.php";
require __DIR__ . "/../modelo/conexion.php";
require __DIR__ . "/../modelo/productos.modelo.php";
require __DIR__ . "/../modelo/pos.modelo.php";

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
$stockInicial = 5000.0;
$productoId = 0;
$ventaId = 0;
$movimientosPrueba = [];

try {
    /* --- 1. Producto de prueba --- */
    $codigo = "PP" . substr((string)time(), -6);
    $productoId = ModeloProductos::mdlCrear([
        "codigo" => $codigo,
        "codigo_barras" => "",
        "nombre" => "PRODUCTO PRUEBA PRESENTACIONES",
        "descripcion" => "prueba automatica",
        "id_categoria" => 0,
        "marca" => "",
        "unidad_medida" => "NIU",
        "precio_compra" => "1.20",
        "precio_venta" => "0.50",
        "stock" => $stockInicial,
        "stock_minimo" => "0",
        "tipo_igv" => 1,
        "codigo_producto_sunat" => "",
        "estado" => 1,
        "imagen" => "",
    ]);
    ok((bool)$productoId, "Producto de prueba creado (id $productoId)");

    $stock = (float)ModeloProductos::mdlObtener($productoId)["stock"];
    ok(abs($stock - $stockInicial) < 0.001, "Stock inicial = $stockInicial (real: $stock)");

    /* --- 2. Presentaciones --- */
    ok(ModeloProductos::mdlGuardarPresentaciones($productoId, [
        ["nombre" => "MILLAR", "factor" => 1000, "precio_venta" => "10.00"],
        ["nombre" => "MEDIO MILLAR", "factor" => 500, "precio_venta" => "6.00"],
    ]), "Presentaciones guardadas");

    $pres = ModeloProductos::mdlListarPresentaciones($productoId);
    ok(count($pres) === 2, "Se listan 2 presentaciones (real: " . count($pres) . ")");
    $millar = null;
    foreach ($pres as $p) {
        if ($p["nombre"] === "MILLAR") {
            $millar = $p;
        }
    }
    ok($millar !== null && (float)$millar["factor"] === 1000.0, "MILLAR tiene factor 1000");

    /* --- 3. Venta: 2 MILLARES (20.00) + 5 UNID base (2.50) --- */
    $cliente = ModeloPOS::mdlClienteDefecto();
    $metodos = ModeloPOS::mdlMetodosPago();
    $efectivo = null;
    foreach ($metodos as $m) {
        if ((int)$m["es_efectivo"] === 1) {
            $efectivo = $m;
            break;
        }
    }
    ok($cliente !== null, "Cliente por defecto disponible");
    ok($efectivo !== null, "Metodo de pago en efectivo disponible");

    $resultado = ModeloPOS::mdlRegistrarVenta([
        "id_cliente" => (int)$cliente["id"],
        "id_usuario" => 1,
        "detalle" => [
            [
                "id_producto" => $productoId,
                "id_presentacion" => (int)$millar["id"],
                "cantidad" => 2,
                "precio" => 10.00,
                "descuento" => 0,
            ],
            [
                "id_producto" => $productoId,
                "id_presentacion" => null,
                "cantidad" => 5,
                "precio" => 0.50,
                "descuento" => 0,
            ],
        ],
        "pagos" => [
            ["id_metodo_pago" => (int)$efectivo["id"], "monto" => 22.50, "referencia" => ""],
        ],
        "observacion" => "prueba presentaciones",
        "permitir_precio_editado" => false,
        "precio_minimo_costo" => false,
    ]);

    ok(!empty($resultado["ok"]), "Venta registrada: " . ($resultado["msg"] ?? $resultado["codigo"] ?? ""));
    if (empty($resultado["ok"])) {
        throw new Exception("La venta fallo: " . json_encode($resultado));
    }
    $ventaId = (int)$resultado["id"];
    ok(abs((float)$resultado["totales"]["total"] - 22.50) < 0.005,
        "Total venta = 22.50 (real: " . $resultado["totales"]["total"] . ")");

    /* --- 4. Stock en unidades base: 5000 - 2000 - 5 = 2995 --- */
    $stock = (float)ModeloProductos::mdlObtener($productoId)["stock"];
    ok(abs($stock - 2995.0) < 0.001, "Stock tras venta = 2995 (real: $stock)");

    /* --- 5. venta_detalle conserva presentacion y factor --- */
    $stmt = $db->prepare(
        "SELECT cantidad, factor, presentacion_nombre, id_presentacion, total
         FROM venta_detalle WHERE id_venta = :id ORDER BY id ASC"
    );
    $stmt->execute([":id" => $ventaId]);
    $lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    ok(count($lineas) === 2, "Venta con 2 lineas (real: " . count($lineas) . ")");
    $lineaMillar = $lineas[0] ?? null;
    ok($lineaMillar && $lineaMillar["presentacion_nombre"] === "MILLAR",
        "Linea 1 registra presentacion MILLAR");
    ok($lineaMillar && (float)$lineaMillar["cantidad"] === 2.0 && (float)$lineaMillar["factor"] === 1000.0,
        "Linea 1: cantidad 2 x factor 1000");
    ok($lineaMillar && abs((float)$lineaMillar["total"] - 20.00) < 0.005,
        "Linea 1 total = 20.00 (real: " . ($lineaMillar["total"] ?? "-") . ")");
    ok($lineas[1] && $lineas[1]["presentacion_nombre"] === null,
        "Linea 2 sin presentacion (unidad base)");

    /* --- 6. Kardex descuento en unidades base (-2005) --- */
    $stmt = $db->prepare(
        "SELECT tipo, cantidad, stock_anterior, stock_posterior, detalle
         FROM movimientos WHERE id_producto = :id AND referencia_tipo = 'VENTA'
         AND referencia_id = :venta"
    );
    $stmt->execute([":id" => $productoId, ":venta" => $ventaId]);
    $movs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    ok(count($movs) === 2, "Kardex con 2 movimientos de venta (real: " . count($movs) . ")");
    $sumaKardex = 0;
    foreach ($movs as $m) {
        $sumaKardex += (float)$m["cantidad"];
    }
    ok(abs($sumaKardex - (-2005.0)) < 0.001, "Kardex total = -2005 unid. base (real: $sumaKardex)");

    /* --- 7. Anulacion: reversa completa --- */
    $anular = ModeloPOS::mdlAnularVenta($ventaId, "prueba presentaciones", 1);
    ok(!empty($anular["ok"]), "Venta anulada");

    $stock = (float)ModeloProductos::mdlObtener($productoId)["stock"];
    ok(abs($stock - $stockInicial) < 0.001, "Stock restaurado = $stockInicial (real: $stock)");
} catch (Exception $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
    $fallos++;
} finally {
    /* --- LIMPIEZA: solo lo que esta prueba creo --- */
    try {
        if ($ventaId > 0) {
            $db->prepare("DELETE FROM caja_movimientos WHERE id_venta = :id")
               ->execute([":id" => $ventaId]);
            $db->prepare("DELETE FROM ventas WHERE id = :id")
               ->execute([":id" => $ventaId]);
        }
        if ($productoId > 0) {
            $db->prepare("DELETE FROM movimientos WHERE id_producto = :id")
               ->execute([":id" => $productoId]);
            $db->prepare("DELETE FROM producto_presentaciones WHERE id_producto = :id")
               ->execute([":id" => $productoId]);
            $db->prepare("DELETE FROM productos WHERE id = :id")
               ->execute([":id" => $productoId]);
        }
        echo "\nLimpieza completada (producto y venta de prueba borrados).\n";
    } catch (Exception $e) {
        echo "[ERROR] Limpieza: " . $e->getMessage() . "\n";
        $fallos++;
    }
}

echo "\n" . ($fallos === 0 ? "TODAS LAS PRUEBAS PASARON" : "$fallos PRUEBA(S) FALLARON") . "\n";
exit($fallos === 0 ? 0 : 1);
