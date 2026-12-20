<?php
/*=====================================================================
 LIMPIEZA DE LOS DATOS DE PRUEBA
 Deja la base limpia conservando el catalogo real (productos y
 categorias que no son de prueba).
   php pruebas/limpiar_pruebas.php
=====================================================================*/

error_reporting(E_ALL);
date_default_timezone_set('America/Lima');

$raiz = dirname(__DIR__);
chdir($raiz);

require_once "modelo/config.php";
require_once "modelo/conexion.php";

$db = Conexion::conectar();

$pasos = [
    "DELETE FROM caja_movimientos",
    "DELETE FROM caja_aperturas",
    "DELETE FROM tickets",
    "DELETE FROM venta_pagos",
    "DELETE FROM venta_detalle",
    "DELETE FROM comprobantes_electronicos",
    "DELETE FROM ventas",
    "DELETE FROM movimientos",
    "DELETE FROM compra_detalle",
    "DELETE FROM compras",
    "DELETE FROM auditoria",
    "DELETE FROM productos WHERE codigo LIKE 'PRUEBA%' OR nombre LIKE 'PRUEBA %'",
    "DELETE FROM categorias WHERE nombre LIKE 'PRUEBA%'",
    "DELETE FROM proveedores WHERE razon_social LIKE 'PRUEBA%'",
    "DELETE FROM clientes WHERE nombre LIKE 'PRUEBA%' OR numero_documento = '00000001'",
    "DELETE FROM usuarios WHERE usuario LIKE 'prueba_%'",
    "DELETE FROM metodos_pago WHERE codigo LIKE 'PRUEBA%' OR nombre LIKE 'PRUEBA %'",
    "UPDATE series SET ultimo_numero = 0",
];

foreach ($pasos as $sql) {
    try {
        $n = $db->exec($sql);
        echo "OK   $sql" . ($n ? " ($n filas)" : "") . PHP_EOL;
    } catch (PDOException $e) {
        echo "ERR  $sql -> " . $e->getMessage() . PHP_EOL;
    }
}

echo PHP_EOL . "Estado final:" . PHP_EOL;
foreach (["productos", "categorias", "clientes", "proveedores", "ventas", "compras",
          "caja_aperturas", "tickets", "comprobantes_electronicos", "movimientos",
          "auditoria", "usuarios"] as $t) {
    $n = (int)$db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    echo "  $t = $n" . PHP_EOL;
}
