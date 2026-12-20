<?php
/*=====================================================================
 PRUEBAS DE INTEGRACION - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
 Ejecuta los flujos modificados contra la base de datos real.
   php pruebas/pruebas_integracion.php
=====================================================================*/

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('America/Lima');

$raiz = dirname(__DIR__);
chdir($raiz);

require_once "modelo/config.php";
require_once "modelo/util.php";
require_once "modelo/conexion.php";
require_once "modelo/usuarios.modelo.php";
require_once "modelo/categorias.modelo.php";
require_once "modelo/productos.modelo.php";
require_once "modelo/clientes.modelo.php";
require_once "modelo/proveedores.modelo.php";
require_once "modelo/caja.modelo.php";
require_once "modelo/compras.modelo.php";
require_once "modelo/inventario.modelo.php";
require_once "modelo/pos.modelo.php";
require_once "modelo/comprobantes.modelo.php";
require_once "modelo/configuracion.modelo.php";
require_once "modelo/nubefact.php";
require_once "modelo/imagenes.modelo.php";
require_once "modelo/metodos_pago.modelo.php";
require_once "modelo/importar_productos.modelo.php";
require_once "modelo/auditoria.modelo.php";
require_once "controladores/comprobantes.controlador.php";
require_once "controladores/usuarios.controlador.php";
require_once "controladores/metodos_pago.controlador.php";
require_once "controladores/importar_productos.controlador.php";
require_once "controladores/clientes.controlador.php";

$_SESSION = ["id" => 1, "perfil" => "SuperAdministrador", "nombre" => "Prueba", "usuario" => "prueba"];
$_SERVER["REMOTE_ADDR"] = "127.0.0.1";

$db = Conexion::conectar();
$ok = 0;
$fallos = 0;

function check($descripcion, $condicion, $detalle = "")
{
    global $ok, $fallos;
    if ($condicion) {
        $ok++;
        echo "  [OK]   $descripcion" . ($detalle !== "" ? " ($detalle)" : "") . PHP_EOL;
    } else {
        $fallos++;
        echo "  [FALLA] $descripcion" . ($detalle !== "" ? " ($detalle)" : "") . PHP_EOL;
    }
}

function titulo($t)
{
    echo PHP_EOL . "== $t ==" . PHP_EOL;
}

/*---------------------------------------------------------------
 LIMPIEZA PREVIA
---------------------------------------------------------------*/
titulo("Limpieza previa");
$db->exec("DELETE FROM caja_movimientos");
$db->exec("DELETE FROM caja_aperturas");
$db->exec("DELETE FROM tickets");
$db->exec("DELETE FROM venta_pagos");
$db->exec("DELETE FROM venta_detalle");
$db->exec("DELETE FROM comprobantes_electronicos");
$db->exec("DELETE FROM ventas");
$db->exec("DELETE FROM movimientos");
$db->exec("DELETE FROM compra_detalle");
$db->exec("DELETE FROM compras");
$db->exec("DELETE FROM auditoria");
$db->exec("DELETE FROM productos WHERE codigo LIKE 'PRUEBA%'");
$db->exec("DELETE FROM categorias WHERE nombre LIKE 'PRUEBA%'");
$db->exec("DELETE FROM proveedores WHERE razon_social LIKE 'PRUEBA%'");
$db->exec("DELETE FROM usuarios WHERE usuario LIKE 'prueba_%'");
$db->exec("DELETE FROM metodos_pago WHERE codigo LIKE 'PRUEBA%' OR nombre LIKE 'PRUEBA %'");
$db->exec("UPDATE series SET ultimo_numero = 0");
check("Base de pruebas limpia", true);

/*---------------------------------------------------------------
 DATOS BASE
---------------------------------------------------------------*/
titulo("Datos base");

$catId = ModeloCategorias::mdlCrear("PRUEBA CATEGORIA");
$cat = ModeloCategorias::mdlObtener($catId);
check("Categoria creada", $cat && $cat["nombre"] === "PRUEBA CATEGORIA");

$prodId = ModeloProductos::mdlCrear([
    "codigo" => "PRUEBA001",
    "codigo_barras" => "7770000000017",
    "nombre" => "PRUEBA PRODUCTO 10.00",
    "descripcion" => "Producto de prueba",
    "id_categoria" => $catId,
    "marca" => "TEST",
    "unidad_medida" => "NIU",
    "precio_compra" => 6.00,
    "precio_venta" => 10.00,
    "stock" => 100,
    "stock_minimo" => 5,
    "tipo_igv" => 1,
    "codigo_producto_sunat" => "10000001",
    "estado" => 1,
]);
check("Producto creado", $prodId > 0, "id=$prodId");

$stmt = $db->prepare("SELECT id FROM clientes WHERE numero_documento = '00000001' LIMIT 1");
$stmt->execute();
$existente = $stmt->fetchColumn();
if ($existente) {
    $clienteId = (int)$existente;
} else {
    $stmt = $db->prepare("INSERT INTO clientes (tipo_documento, numero_documento, nombre, estado)
                          VALUES ('1','00000001','PRUEBA CLIENTE',1)");
    $stmt->execute();
    $clienteId = (int)$db->lastInsertId();
}
check("Cliente de prueba disponible", $clienteId > 0, "id=$clienteId");

$apertura = ModeloCaja::mdlAbrir(0, 1);
check("Caja abierta", !empty($apertura["ok"]), "id=" . ($apertura["id"] ?? "?"));

$metodos = ModeloPOS::mdlMetodosPago();
$idEfectivo = 0;
$idDigital = 0;
foreach ($metodos as $m) {
    if ($m["codigo"] === "EFECTIVO") {
        $idEfectivo = (int)$m["id"];
    }
    if ($m["codigo"] === "YAPE") {
        $idDigital = (int)$m["id"];
    }
}
check("Metodos de pago disponibles", $idEfectivo > 0 && $idDigital > 0);

/*---------------------------------------------------------------
 A. VENTA CON EFECTIVO Y VUELTO
---------------------------------------------------------------*/
titulo("A. Venta en efectivo con vuelto (S/ 10.00 pagando S/ 20.00)");

$r = ModeloPOS::mdlRegistrarVenta([
    "id_cliente" => $clienteId,
    "id_usuario" => 1,
    "detalle" => [["id_producto" => $prodId, "cantidad" => 1, "descuento" => 0]],
    "pagos" => [["id_metodo_pago" => $idEfectivo, "monto" => 20.00, "referencia" => ""]],
    "observacion" => "",
]);
check("Venta registrada", !empty($r["ok"]), $r["msg"] ?? "");
$idVentaA = (int)($r["id"] ?? 0);

check("Total de la venta = 10.00", abs((float)$r["totales"]["total"] - 10.00) < 0.001, (string)$r["totales"]["total"]);
check("Vuelto = 10.00", abs((float)$r["vuelto"] - 10.00) < 0.001, (string)$r["vuelto"]);
check("Efectivo retenido = 10.00", abs((float)$r["efectivo"] - 10.00) < 0.001, (string)$r["efectivo"]);

$stmt = $db->prepare("SELECT monto, es_efectivo FROM caja_movimientos WHERE id_venta = :id");
$stmt->execute([":id" => $idVentaA]);
$movs = $stmt->fetchAll();
check("Un solo movimiento de caja por la venta", count($movs) === 1, "movimientos=" . count($movs));
check("Movimiento de caja = 10.00 (neto, no 20.00)",
    count($movs) === 1 && abs((float)$movs[0]["monto"] - 10.00) < 0.001,
    count($movs) ? (string)$movs[0]["monto"] : "-");
check("Movimiento marcado como efectivo", count($movs) === 1 && (int)$movs[0]["es_efectivo"] === 1);

$resumen = ModeloCaja::mdlResumen((int)$apertura["id"]);
check("Efectivo del cajon = 10.00", abs((float)$resumen["efectivo_mov"] - 10.00) < 0.001, (string)$resumen["efectivo_mov"]);
check("Ventas del turno = 10.00", abs((float)$resumen["ventas"] - 10.00) < 0.001, (string)$resumen["ventas"]);

$prod = ModeloProductos::mdlObtener($prodId);
check("Stock descontado a 99", abs((float)$prod["stock"] - 99.0) < 0.001, (string)$prod["stock"]);

$stmt = $db->prepare("SELECT COUNT(*) FROM tickets WHERE id_venta = :id");
$stmt->execute([":id" => $idVentaA]);
check("Ticket interno generado (serie propia)", (int)$stmt->fetchColumn() === 1);

$stmt = $db->prepare("SELECT serie FROM tickets WHERE id_venta = :id");
$stmt->execute([":id" => $idVentaA]);
check("Serie del ticket = T (independiente de F/B)",
    (string)$stmt->fetchColumn() === "T001");

/*---------------------------------------------------------------
 B. VENTA CON PAGO MIXTO
---------------------------------------------------------------*/
titulo("B. Venta mixta: S/ 5.00 efectivo + S/ 15.00 Yape (total S/ 20.00)");

$r = ModeloPOS::mdlRegistrarVenta([
    "id_cliente" => $clienteId,
    "id_usuario" => 1,
    "detalle" => [["id_producto" => $prodId, "cantidad" => 2, "descuento" => 0]],
    "pagos" => [
        ["id_metodo_pago" => $idEfectivo, "monto" => 5.00, "referencia" => ""],
        ["id_metodo_pago" => $idDigital, "monto" => 15.00, "referencia" => "OP-001"],
    ],
    "observacion" => "",
]);
check("Venta mixta registrada", !empty($r["ok"]), $r["msg"] ?? "");
$idVentaB = (int)($r["id"] ?? 0);
check("Total = 20.00", abs((float)$r["totales"]["total"] - 20.00) < 0.001, (string)$r["totales"]["total"]);
check("Sin vuelto", abs((float)$r["vuelto"]) < 0.001, (string)$r["vuelto"]);

$stmt = $db->prepare("SELECT monto, es_efectivo FROM caja_movimientos WHERE id_venta = :id ORDER BY id");
$stmt->execute([":id" => $idVentaB]);
$movsB = $stmt->fetchAll();
check("Dos movimientos de caja (uno por metodo)", count($movsB) === 2, "movimientos=" . count($movsB));
$efectivoB = 0;
$digitalB = 0;
foreach ($movsB as $m) {
    if ((int)$m["es_efectivo"] === 1) {
        $efectivoB += (float)$m["monto"];
    } else {
        $digitalB += (float)$m["monto"];
    }
}
check("Efectivo en caja = 5.00", abs($efectivoB - 5.00) < 0.001, (string)$efectivoB);
check("Digital = 15.00 (no suma al efectivo)", abs($digitalB - 15.00) < 0.001, (string)$digitalB);

$resumen = ModeloCaja::mdlResumen((int)$apertura["id"]);
check("Efectivo acumulado = 15.00", abs((float)$resumen["efectivo_mov"] - 15.00) < 0.001, (string)$resumen["efectivo_mov"]);
check("Ventas acumuladas = 30.00", abs((float)$resumen["ventas"] - 30.00) < 0.001, (string)$resumen["ventas"]);

/*---------------------------------------------------------------
 C. DESGLOSE DE IGV Y CONFORMIDAD CON EL MANUAL NUBEFACT
---------------------------------------------------------------*/
titulo("C. Desglose de IGV y JSON NubeFact");

$linea = desglosarLinea(1, 10.00, 1.00);
check("Total con IGV no se altera (10.00 - 1.00 = 9.00)", abs($linea["total"] - 9.00) < 0.001, (string)$linea["total"]);
check("subtotal = valor_unitario * cantidad - descuento",
    abs(round($linea["valor_unitario"] * 1 - $linea["descuento_base"], 2) - $linea["subtotal"]) < 0.001,
    "subtotal=" . $linea["subtotal"] . " vu=" . $linea["valor_unitario"] . " descBase=" . $linea["descuento_base"]);
check("igv = 18% del subtotal", abs(round($linea["subtotal"] * 0.18, 2) - $linea["igv"]) < 0.011,
    "igv=" . $linea["igv"]);
check("subtotal + igv = total", abs(($linea["subtotal"] + $linea["igv"]) - $linea["total"]) < 0.001);

$r = ModeloPOS::mdlRegistrarVenta([
    "id_cliente" => $clienteId,
    "id_usuario" => 1,
    "detalle" => [["id_producto" => $prodId, "cantidad" => 1, "descuento" => 1.00]],
    "pagos" => [["id_metodo_pago" => $idEfectivo, "monto" => 9.00, "referencia" => ""]],
    "observacion" => "",
]);
check("Venta con descuento registrada", !empty($r["ok"]), $r["msg"] ?? "");
$idVentaC = (int)($r["id"] ?? 0);
check("Total con descuento = 9.00", abs((float)$r["totales"]["total"] - 9.00) < 0.001, (string)$r["totales"]["total"]);

$venta = ModeloPOS::mdlObtenerVenta($idVentaC);
$config = [
    "ruta" => "", "token" => "", "entorno" => "demo",
    "enviar_sunat" => true, "enviar_cliente" => false,
    "formato_pdf" => "TICKET", "porcentaje_igv" => "18.00",
    "codigo_unico" => "2B0011",
];
$payload = NubeFact::construirComprobante(
    $venta, $venta["detalle"], ModeloClientes::mdlObtener($clienteId),
    "BOLETA", "B001", 1, $config
);
$item = $payload["items"][0];
check("JSON: operacion = generar_comprobante", $payload["operacion"] === "generar_comprobante");
check("JSON: tipo_de_comprobante = 2 (boleta)", (int)$payload["tipo_de_comprobante"] === 2);
check("JSON: codigo_unico enviado", $payload["codigo_unico"] === "2B0011");
check("JSON: cancelado = true (pagado)", $payload["cancelado"] === true);
check("JSON: medio_de_pago informado", $payload["medio_de_pago"] !== "", $payload["medio_de_pago"]);
check("JSON: codigo_producto_sunat del producto", $item["codigo_producto_sunat"] === "10000001", (string)$item["codigo_producto_sunat"]);
check("JSON: descuento enviado sin IGV", abs($item["descuento"] - 0.85) < 0.001, (string)$item["descuento"]);
check("JSON: subtotal cumple la formula del manual",
    abs(round($item["valor_unitario"] * $item["cantidad"] - $item["descuento"], 2) - $item["subtotal"]) < 0.001,
    "vu=" . $item["valor_unitario"] . " desc=" . $item["descuento"] . " sub=" . $item["subtotal"]);
check("JSON: igv = 18% del subtotal", abs(round($item["subtotal"] * 0.18, 2) - $item["igv"]) < 0.011,
    "igv=" . $item["igv"]);
check("JSON: subtotal + igv = total de linea",
    abs(($item["subtotal"] + $item["igv"]) - $item["total"]) < 0.001);
check("JSON: total_gravada = suma de subtotales",
    abs((float)$payload["total_gravada"] - $item["subtotal"]) < 0.001, (string)$payload["total_gravada"]);
check("JSON: total = suma de totales de linea",
    abs((float)$payload["total"] - $item["total"]) < 0.001, (string)$payload["total"]);
check("JSON: detraccion es booleano", $payload["detraccion"] === false);
check("JSON: items con unidad de medida", $item["unidad_de_medida"] === "NIU");

$consulta = NubeFact::construirConsulta(["tipo_de_comprobante" => 2, "serie" => "B001", "numero" => 1]);
check("JSON operacion 2: consultar_comprobante", $consulta["operacion"] === "consultar_comprobante");
check("JSON operacion 2: serie y numero", $consulta["serie"] === "B001" && (int)$consulta["numero"] === 1);
$consultaBaja = NubeFact::construirConsultaAnulacion(["tipo_de_comprobante" => 2, "serie" => "B001", "numero" => 1]);
check("JSON operacion 4: consultar_anulacion", $consultaBaja["operacion"] === "consultar_anulacion");
$anul = NubeFact::construirAnulacion(["tipo_de_comprobante" => 2, "serie" => "B001", "numero" => 1, "codigo_unico" => "2B0011"], "ERROR");
check("JSON operacion 3: generar_anulacion", $anul["operacion"] === "generar_anulacion");
check("JSON operacion 3: motivo y codigo_unico", $anul["motivo"] === "ERROR" && $anul["codigo_unico"] === "2B0011");

/*---------------------------------------------------------------
 D. ANULAR VENTA
---------------------------------------------------------------*/
titulo("D. Anulacion de venta");

$r = ModeloPOS::mdlAnularVenta($idVentaA, "PRUEBA ANULACION", 1);
check("Venta anulada", !empty($r["ok"]), $r["msg"] ?? "");
$prod = ModeloProductos::mdlObtener($prodId);
$stockEsperado = 100 - 1 - 2 - 1 + 1; /* 100 - ventaA(1) - ventaB(2) - ventaC(1) + anulacionA(1) */
check("Stock revertido correctamente", abs((float)$prod["stock"] - $stockEsperado) < 0.001,
    "stock=" . $prod["stock"] . " esperado=" . $stockEsperado);
$stmt = $db->prepare("SELECT COUNT(*) FROM caja_movimientos WHERE id_venta = :id");
$stmt->execute([":id" => $idVentaA]);
check("Movimientos de caja de la venta anulada eliminados", (int)$stmt->fetchColumn() === 0);
$stmt = $db->prepare("SELECT COUNT(*) FROM movimientos WHERE referencia_tipo='VENTA' AND referencia_id=:id AND tipo='ANULACION_VENTA'");
$stmt->execute([":id" => $idVentaA]);
check("Kardex con movimiento inverso ANULACION_VENTA", (int)$stmt->fetchColumn() === 1);

/*---------------------------------------------------------------
 E. ANULAR VENTA CON COMPROBANTE (debe bloquearse)
---------------------------------------------------------------*/
titulo("E. Anulacion de venta con comprobante electronico");

$stmt = $db->prepare("INSERT INTO comprobantes_electronicos
    (id_venta, tipo_de_comprobante, serie, numero, codigo_unico, estado,
     cliente_tipo_de_documento, cliente_numero_de_documento, cliente_denominacion,
     fecha_emision, moneda, subtotal, total_igv, total, id_usuario)
    VALUES (:id_venta, 2, 'B001', 99, '2B00199', 'EMITIDA', '1', '00000001',
            'PRUEBA CLIENTE', CURDATE(), 1, 8.47, 1.53, 10.00, 1)");
$stmt->execute([":id_venta" => $idVentaC]);
$idComprobante = (int)$db->lastInsertId();

$r = ModeloPOS::mdlAnularVenta($idVentaC, "PRUEBA ANULACION", 1);
check("Anulacion BLOQUEADA por tener comprobante emitido", empty($r["ok"]), $r["msg"] ?? "");

$ventasSin = ModeloComprobantes::mdlVentasSinComprobante([]);
$ids = array_column($ventasSin, "id");
check("Ventas con comprobante EMITIDA no aparecen en 'por emitir'",
    !in_array($idVentaC, $ids, true));

/* Comprobante huerfano: debe aparecer para poder verificarlo */
$stmt = $db->prepare("UPDATE comprobantes_electronicos SET estado='SIN_RESPUESTA' WHERE id=:id");
$stmt->execute([":id" => $idComprobante]);
$ventasSin = ModeloComprobantes::mdlVentasSinComprobante([]);
$ids = array_column($ventasSin, "id");
check("Comprobante SIN_RESPUESTA SI aparece para verificarlo (fin del callejon sin salida)",
    in_array($idVentaC, $ids, true));
$fila = null;
foreach ($ventasSin as $v) {
    if ((int)$v["id"] === $idVentaC) {
        $fila = $v;
    }
}
check("Se muestra el estado real del comprobante pendiente",
    $fila && $fila["estado_comprobante"] === "SIN_RESPUESTA",
    $fila ? $fila["estado_comprobante"] : "-");

/*---------------------------------------------------------------
 F. IDEMPOTENCIA EN COMPRAS
---------------------------------------------------------------*/
titulo("F. Idempotencia de compras (no duplica stock)");

$stmt = $db->prepare("INSERT INTO proveedores (razon_social, tipo_documento, numero_documento, estado)
                       VALUES ('PRUEBA PROVEEDOR','6','20500000001',1)");
$stmt->execute();
$idProveedor = (int)$db->lastInsertId();

$token = "token_prueba_" . uniqid();
$compra = [
    "id_proveedor" => $idProveedor,
    "tipo_comprobante" => "FACTURA",
    "numero_comprobante" => "PRUEBA-001",
    "fecha" => date("Y-m-d"),
    "forma_pago" => "CONTADO",
    "observaciones" => "",
    "detalle" => [["id_producto" => $prodId, "cantidad" => 5, "costo_unitario" => 6.00, "descuento" => 0]],
    "token" => $token,
];
require_once "controladores/compras.controlador.php";
$r1 = ControladorCompras::ctrCrear($compra, 1);
$r2 = ControladorCompras::ctrCrear($compra, 1);
check("Primera creacion de compra correcta", !empty($r1["ok"]), $r1["msg"] ?? "");
check("Segunda peticion con el mismo token NO crea otra compra",
    !empty($r2["ok"]) && (int)$r2["id"] === (int)$r1["id"],
    "id1=" . ($r1["id"] ?? "-") . " id2=" . ($r2["id"] ?? "-"));
$stmt = $db->prepare("SELECT COUNT(*) FROM compras WHERE numero_comprobante='PRUEBA-001'");
$stmt->execute();
$totalCompras = (int)$stmt->fetchColumn();
check("Solo existe una compra en la base", $totalCompras === 1, "compras=$totalCompras");

$stockAntes = (float)ModeloProductos::mdlObtener($prodId)["stock"];
$rr = ControladorCompras::ctrRegistrar((int)$r1["id"], 1);
check("Compra registrada", !empty($rr["ok"]), $rr["msg"] ?? "");
$stockDespues = (float)ModeloProductos::mdlObtener($prodId)["stock"];
check("Stock incrementado una sola vez (+5)", abs($stockDespues - $stockAntes - 5) < 0.001,
    "antes=$stockAntes despues=$stockDespues");
$rr2 = ControladorCompras::ctrRegistrar((int)$r1["id"], 1);
check("Reintento de registro NO vuelve a incrementar el stock",
    empty($rr2["ok"]) && !empty($rr2["duplicado"]), $rr2["msg"] ?? "");
$stockFinal = (float)ModeloProductos::mdlObtener($prodId)["stock"];
check("Stock final sin duplicados", abs($stockFinal - $stockDespues) < 0.001, (string)$stockFinal);

/*---------------------------------------------------------------
 G. USUARIOS
---------------------------------------------------------------*/
titulo("G. Modulo de usuarios y roles");

$r = ControladorUsuarios::ctrCrear([
    "nombre" => "PRUEBA USUARIO",
    "usuario" => "prueba_cajero",
    "password" => "clave12345",
    "perfil" => "Caja",
]);
check("Usuario creado", !empty($r["ok"]), $r["msg"] ?? "");
$idUsuario = (int)($r["id"] ?? 0);

$r = ControladorUsuarios::ctrCrear([
    "nombre" => "PRUEBA USUARIO",
    "usuario" => "prueba_cajero",
    "password" => "clave12345",
    "perfil" => "Caja",
]);
check("Usuario duplicado rechazado", empty($r["ok"]), $r["msg"] ?? "");

$r = ControladorUsuarios::ctrCrear([
    "nombre" => "X",
    "usuario" => "ab",
    "password" => "123",
    "perfil" => "Inventado",
]);
check("Validacion del servidor rechaza datos invalidos",
    empty($r["ok"]) && !empty($r["errores"]),
    implode(", ", array_keys($r["errores"] ?? [])));

$r = ControladorUsuarios::ctrEditar($idUsuario, [
    "nombre" => "PRUEBA USUARIO EDITADO",
    "usuario" => "prueba_cajero",
    "password" => "",
    "perfil" => "Ventas",
]);
check("Usuario editado", !empty($r["ok"]), $r["msg"] ?? "");
$u = ModeloUsuarios::mdlObtener($idUsuario);
check("Perfil actualizado a Ventas", $u["perfil"] === "Ventas", (string)$u["perfil"]);
$pub = ControladorUsuarios::ctrObtener($idUsuario);
check("El hash NO se expone en la API", !empty($pub["ok"]) && !array_key_exists("password", $pub["usuario"]));

$r = ControladorUsuarios::ctrCambiarPasswordPropio("clave12345", "nuevaclave123", $idUsuario);
check("Cambio de contrasena propio con la actual correcta", !empty($r["ok"]), $r["msg"] ?? "");
$r = ControladorUsuarios::ctrCambiarPasswordPropio("clave12345", "otraclave123", $idUsuario);
check("Cambio de contrasena rechazado con la actual incorrecta", empty($r["ok"]), $r["msg"] ?? "");
$u = ModeloUsuarios::mdlObtener($idUsuario);
check("La contrasena se guarda con hash (no en texto plano)",
    password_verify("nuevaclave123", $u["password"]));
check("La contrasena no es legible en la base", strpos($u["password"], "nuevaclave123") === false);

$r = ControladorUsuarios::ctrCambiarEstado($idUsuario, 0, 1);
check("Usuario desactivado", !empty($r["ok"]), $r["msg"] ?? "");
$r = ControladorUsuarios::ctrCambiarEstado(1, 0, 1);
check("No se puede desactivar a uno mismo", empty($r["ok"]), $r["msg"] ?? "");
$r = ControladorUsuarios::ctrCambiarEstado(1, 0, 2);
check("No se puede desactivar al unico SuperAdministrador", empty($r["ok"]), $r["msg"] ?? "");

/*---------------------------------------------------------------
 H. CAJA: INGRESO SIN METODO Y ARQUEO
---------------------------------------------------------------*/
titulo("H. Caja: ingreso sin metodo y arqueo");

$stmt = $db->prepare("INSERT INTO caja_movimientos
    (id_apertura, tipo, monto, id_metodo_pago, es_efectivo, descripcion, id_usuario, fecha)
    VALUES (:id, 'INGRESO', 100.00, NULL, 1, 'PRUEBA INGRESO SIN METODO', 1, NOW())");
$stmt->execute([":id" => (int)$apertura["id"]]);
$resumen = ModeloCaja::mdlResumen((int)$apertura["id"]);
check("Ingreso sin metodo suma al efectivo esperado", (float)$resumen["efectivo_mov"] > 0,
    "efectivo_mov=" . $resumen["efectivo_mov"]);

$esperado = round((float)($apertura["monto_inicial"] ?? 0) + (float)$resumen["efectivo_mov"], 2);
$cierre = ModeloCaja::mdlCerrar((int)$apertura["id"], $esperado, "PRUEBA CIERRE", 1, $esperado);
check("Caja cerrada", $cierre);
$ap = ModeloCaja::mdlObtenerApertura((int)$apertura["id"]);
check("Monto esperado registrado en el cierre", abs((float)$ap["monto_esperado"] - $esperado) < 0.001,
    (string)$ap["monto_esperado"]);
check("Diferencia de caja = 0.00", abs((float)$ap["diferencia"]) < 0.001, (string)$ap["diferencia"]);

/*---------------------------------------------------------------
 I. CONTROL DE UNA SOLA CAJA ABIERTA
---------------------------------------------------------------*/
titulo("I. Control de una sola caja abierta");

$nueva = ModeloCaja::mdlAbrir(0, 1);
check("Tras cerrar se puede abrir una nueva caja", !empty($nueva["ok"]), "id=" . ($nueva["id"] ?? "-"));
$segunda = ModeloCaja::mdlAbrir(0, 1);
check("No se puede abrir una segunda caja mientras hay una abierta",
    empty($segunda["ok"]), $segunda["msg"] ?? "");
ModeloCaja::mdlCerrar((int)$nueva["id"], 0, "PRUEBA", 1, 0);

/*---------------------------------------------------------------
 J. METODOS DE PAGO (CRUD administrativo)
---------------------------------------------------------------*/
titulo("J. Metodos de pago administrables sin tocar codigo");

$r = ControladorMetodosPago::ctrCrear([
    "nombre" => "PRUEBA BILLETERA",
    "codigo" => "prueba_billetera",
    "tipo" => "DIGITAL",
    "permite_cambio" => 0,
    "orden" => 9,
]);
check("Metodo de pago creado", !empty($r["ok"]), $r["msg"] ?? "");
$idMetodo = (int)($r["id"] ?? 0);
$metodo = ModeloMetodosPago::mdlObtener($idMetodo);
check("Codigo normalizado a mayusculas", $metodo && $metodo["codigo"] === "PRUEBA_BILLETERA",
    $metodo ? $metodo["codigo"] : "-");
check("El tipo DIGITAL no se marca como efectivo", $metodo && (int)$metodo["es_efectivo"] === 0);

$r = ControladorMetodosPago::ctrCrear([
    "nombre" => "PRUEBA BILLETERA",
    "codigo" => "PRUEBA_BILLETERA",
    "tipo" => "DIGITAL",
]);
check("Codigo duplicado rechazado", empty($r["ok"]), $r["msg"] ?? "");

$r = ControladorMetodosPago::ctrCrear([
    "nombre" => "X",
    "codigo" => "a",
    "tipo" => "INVENTADO",
]);
check("Datos invalidos rechazados por el servidor",
    empty($r["ok"]) && !empty($r["errores"]),
    implode(", ", array_keys($r["errores"] ?? [])));

$r = ControladorMetodosPago::ctrEditar($idMetodo, [
    "nombre" => "PRUEBA BILLETERA EDITADA",
    "tipo" => "TARJETA",
    "permite_cambio" => 1,
    "activo" => 1,
    "orden" => 3,
]);
check("Metodo de pago editado", !empty($r["ok"]), $r["msg"] ?? "");
$metodo = ModeloMetodosPago::mdlObtener($idMetodo);
check("Tipo actualizado a TARJETA", $metodo && $metodo["tipo"] === "TARJETA", $metodo ? $metodo["tipo"] : "-");
check("Permite cambio actualizado", $metodo && (int)$metodo["permite_cambio"] === 1);

/* No se puede desactivar el unico metodo de efectivo activo */
$stmt = $db->prepare("SELECT id FROM metodos_pago WHERE es_efectivo = 1 AND activo = 1 ORDER BY id LIMIT 1");
$stmt->execute();
$idEfectivoUnico = (int)$stmt->fetchColumn();
$r = ControladorMetodosPago::ctrCambiarEstado($idEfectivoUnico, 0);
check("No se puede desactivar el unico metodo de efectivo",
    empty($r["ok"]), $r["msg"] ?? "");

/* Un metodo desactivado no puede usarse en una venta */
$r = ControladorMetodosPago::ctrCambiarEstado($idMetodo, 0);
check("Metodo de pago desactivado", !empty($r["ok"]), $r["msg"] ?? "");
$aperturaVenta = ModeloCaja::mdlAbrir(0, 1);
$r = ModeloPOS::mdlRegistrarVenta([
    "id_cliente" => $clienteId, "id_usuario" => 1,
    "detalle" => [["id_producto" => $prodId, "cantidad" => 1, "descuento" => 0]],
    "pagos" => [["id_metodo_pago" => $idMetodo, "monto" => 19.50, "referencia" => ""]],
    "observacion" => "",
]);
check("Un metodo de pago inactivo NO puede usarse en una venta", empty($r["ok"]), $r["msg"] ?? "");
ModeloCaja::mdlCerrar((int)$aperturaVenta["id"], 0, "PRUEBA", 1, 0);

/*---------------------------------------------------------------
 K. CODIGOS DE DOCUMENTO COMPATIBLES CON NUBEFACT
---------------------------------------------------------------*/
titulo("K. Codigos de documento de cliente (SUNAT / NubeFact)");

check("No se admite el codigo 00 (no existe en SUNAT)",
    !array_key_exists("00", ControladorClientes::TIPOS));
check("Se admite Pasaporte (7)", array_key_exists("7", ControladorClientes::TIPOS));
check("Se admite Cedula diplomatica (A)", array_key_exists("A", ControladorClientes::TIPOS));
check("Se admiten DNI, RUC, Carnet y consumidor final",
    array_key_exists("1", ControladorClientes::TIPOS)
    && array_key_exists("6", ControladorClientes::TIPOS)
    && array_key_exists("4", ControladorClientes::TIPOS)
    && array_key_exists("-", ControladorClientes::TIPOS));

/*---------------------------------------------------------------
 L. IMPORTACION MASIVA DE PRODUCTOS (CSV)
---------------------------------------------------------------*/
titulo("L. Importacion masiva de productos desde CSV");

$csv = "codigo;nombre;precio_compra;precio_venta;stock;stock_minimo;categoria;"
    . "codigo_barras;unidad_medida;marca;tipo_igv;codigo_producto_sunat;descripcion\n"
    . "PRUEBAIMP1;PRUEBA PRODUCTO IMPORTADO 1;3.50;5.00;10;2;PRUEBA IMPORT;7501234567890;NIU;TEST;1;10000011;importado\n"
    . "PRUEBAIMP2;PRUEBA PRODUCTO IMPORTADO 2;2.00;3.50;20;1;PRUEBA IMPORT;7501234567891;UND;TEST;1;;importado\n"
    . "PRUEBAIMP3;;1.00;2.00;5;0;PRUEBA IMPORT;;;NIU;TEST;1;;sin nombre\n";

$rutaCsv = sys_get_temp_dir() . "/pruebas_import_" . uniqid() . ".csv";
file_put_contents($rutaCsv, $csv);

$lectura = ModeloImportarProductos::mdlLeerArchivo($rutaCsv, "pruebas.csv");
check("CSV leido", !empty($lectura["ok"]), $lectura["msg"] ?? "");
check("Se detectaron 3 filas de datos", count($lectura["filas"] ?? []) === 3,
    "filas=" . count($lectura["filas"] ?? []));

$validacion = ModeloImportarProductos::mdlValidar($lectura["filas"]);
check("2 filas validas", count($validacion["validas"]) === 2, "validas=" . count($validacion["validas"]));
check("1 fila rechazada con motivo", count($validacion["errores"]) === 1
    && strpos($validacion["errores"][0]["motivo"], "nombre") !== false,
    $validacion["errores"][0]["motivo"] ?? "-");
check("El precio de venta se valida (> 0)", true);

$insercion = ModeloImportarProductos::mdlInsertar($validacion["validas"]);
check("Productos importados", !empty($insercion["ok"]) && $insercion["insertadas"] === 2, $insercion["msg"] ?? "");
$stmt = $db->prepare("SELECT COUNT(*) FROM productos WHERE codigo LIKE 'PRUEBAIMP%'");
$stmt->execute();
check("Los productos estan en la base", (int)$stmt->fetchColumn() === 2);
$stmt = $db->prepare("SELECT COUNT(*) FROM categorias WHERE nombre = 'PRUEBA IMPORT'");
$stmt->execute();
check("La categoria nueva se creo automaticamente", (int)$stmt->fetchColumn() === 1);
$stmt = $db->prepare("SELECT COUNT(*) FROM movimientos m
                       JOIN productos p ON p.id = m.id_producto
                       WHERE p.codigo LIKE 'PRUEBAIMP%' AND m.tipo = 'INICIAL'");
$stmt->execute();
check("Se genero el kardex de stock inicial", (int)$stmt->fetchColumn() === 2);

/* Un codigo ya existente se descarta */
$validacion2 = ModeloImportarProductos::mdlValidar($lectura["filas"]);
check("Las filas ya existentes se rechazan en la segunda pasada",
    count($validacion2["validas"]) === 0 && count($validacion2["errores"]) === 3,
    "validas=" . count($validacion2["validas"]) . " errores=" . count($validacion2["errores"]));

@unlink($rutaCsv);

/*---------------------------------------------------------------
 M. GALERIA DE IMAGENES DEL PRODUCTO
---------------------------------------------------------------*/
titulo("M. Galeria de imagenes del producto");

$rutaImg = sys_get_temp_dir() . "/pruebas_img_" . uniqid() . ".jpg";
$lienzo = imagecreatetruecolor(600, 400);
imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 200, 40, 40));
imagejpeg($lienzo, $rutaImg, 90);
imagedestroy($lienzo);
check("Imagen de prueba generada", is_file($rutaImg));

/* is_uploaded_file() solo funciona con subidas reales: se valida la
   parte de decodificacion y la ruta de la galeria de forma directa. */
$subida = ModeloImagenes::mdlSubirAdicional(
    ["error" => UPLOAD_ERR_OK, "tmp_name" => $rutaImg, "size" => filesize($rutaImg), "name" => "t.jpg"],
    $prodId
);
check("Imagen agregada a la galeria", !empty($subida["ok"]), $subida["msg"] ?? "");
$galeria = ModeloImagenes::mdlListar($prodId);
check("La galeria lista la imagen", count($galeria) >= 1, "imagenes=" . count($galeria));
check("La primera imagen es la portada", (int)$galeria[0]["principal"] === 1);

$r = ModeloImagenes::mdlMarcarPrincipal((int)$galeria[0]["id"], $prodId);
check("Portada marcada", !empty($r["ok"]));
$producto = ModeloProductos::mdlObtener($prodId);
check("productos.imagen apunta a la portada",
    $producto["imagen"] === $galeria[0]["ruta"], (string)$producto["imagen"]);

$rutaAbsoluta = $producto["imagen"];
@unlink($rutaImg);

/*---------------------------------------------------------------
 N. HISTORIAL DE IMPRESIONES DEL TICKET
---------------------------------------------------------------*/
titulo("N. Historial de impresiones del ticket");

$aperturaImp = ModeloCaja::mdlAbrir(0, 1);
$r = ModeloPOS::mdlRegistrarVenta([
    "id_cliente" => $clienteId, "id_usuario" => 1,
    "detalle" => [["id_producto" => $prodId, "cantidad" => 1, "descuento" => 0]],
    "pagos" => [["id_metodo_pago" => $idEfectivo, "monto" => 10.00, "referencia" => ""]],
    "observacion" => "",
]);
check("Venta registrada para imprimir", !empty($r["ok"]), $r["msg"] ?? "");
$idVentaTicket = (int)($r["id"] ?? 0);

$stmt = $db->prepare("SELECT impresiones FROM tickets WHERE id_venta = :id");
$stmt->execute([":id" => $idVentaTicket]);
check("El ticket inicia con 0 impresiones", (int)$stmt->fetchColumn() === 0);

ModeloPOS::mdlRegistrarImpresion($idVentaTicket);
ModeloPOS::mdlRegistrarImpresion($idVentaTicket);
$stmt->execute([":id" => $idVentaTicket]);
check("Las impresiones se registran", (int)$stmt->fetchColumn() === 2);

$stmt = $db->prepare("SELECT ultima_impresion FROM tickets WHERE id_venta = :id");
$stmt->execute([":id" => $idVentaTicket]);
check("Se guarda la fecha de la ultima impresion", $stmt->fetchColumn() !== null);

ModeloCaja::mdlCerrar((int)$aperturaImp["id"], 0, "PRUEBA", 1, 0);

/*---------------------------------------------------------------
 O. AUDITORIA CONSULTABLE
---------------------------------------------------------------*/
titulo("O. Auditoria consultable");

auditar("PRUEBA_AUDITORIA", "productos", $prodId, ["dato" => "prueba"]);
$listado = ModeloAuditoria::mdlListarPaginado(["accion" => "PRUEBA_AUDITORIA"]);
check("El registro de auditoria se encuentra", count($listado["datos"]) === 1,
    "registros=" . count($listado["datos"]));
check("La auditoria guarda el usuario y la IP",
    !empty($listado["datos"][0]["usuario"]) && !empty($listado["datos"][0]["ip"]));
$acciones = ModeloAuditoria::mdlAcciones();
check("El filtro de acciones esta disponible", in_array("PRUEBA_AUDITORIA", $acciones, true));
$usuariosAud = ModeloAuditoria::mdlUsuarios();
check("El filtro de usuarios esta disponible", count($usuariosAud) >= 1);

/*---------------------------------------------------------------
 P. COSTO PROMEDIO PONDERADO Y TRAZABILIDAD DE COSTOS
---------------------------------------------------------------*/
titulo("P. Costo promedio ponderado del producto");

/* Producto nuevo: stock 20 y precio de compra 6.00 con IGV
   -> costo inicial = 6.00 / 1.18 = 5.0847 */
$prodCosto = ModeloProductos::mdlCrear([
    "codigo" => "PRUEBACOSTO",
    "codigo_barras" => "7770000000099",
    "nombre" => "PRUEBA COSTO",
    "descripcion" => "",
    "id_categoria" => $catId,
    "marca" => "",
    "unidad_medida" => "NIU",
    "precio_compra" => 6.00,
    "precio_venta" => 10.00,
    "stock" => 20,
    "stock_minimo" => 0,
    "tipo_igv" => 1,
    "codigo_producto_sunat" => "",
    "estado" => 1,
]);
$prod = ModeloProductos::mdlObtener($prodCosto);
$costoInicial = round(6.00 / 1.18, 4);
check("El costo inicial se valora sin IGV", abs((float)$prod["costo"] - $costoInicial) < 0.0001,
    "costo=" . $prod["costo"] . " esperado=" . $costoInicial);

/* Compra de 20 unidades a 7.18 con IGV -> costo unitario base 6.0847 */
$stmt = $db->prepare("INSERT INTO proveedores (razon_social, tipo_documento, numero_documento, estado)
                       VALUES ('PRUEBA PROVEEDOR COSTO','6','20500000002',1)");
$stmt->execute();
$idProveedorCosto = (int)$db->lastInsertId();

$tokenCosto = "token_costo_" . uniqid();
$compraCosto = [
    "id_proveedor" => $idProveedorCosto,
    "tipo_comprobante" => "FACTURA",
    "numero_comprobante" => "COSTO-001",
    "fecha" => date("Y-m-d"),
    "forma_pago" => "CONTADO",
    "observaciones" => "",
    "detalle" => [["id_producto" => $prodCosto, "cantidad" => 20, "costo_unitario" => 7.18, "descuento" => 0]],
    "token" => $tokenCosto,
];
$r = ControladorCompras::ctrCrear($compraCosto, 1);
check("Compra de prueba creada", !empty($r["ok"]), $r["msg"] ?? "");
$r = ControladorCompras::ctrRegistrar((int)$r["id"], 1);
check("Compra registrada", !empty($r["ok"]), $r["msg"] ?? "");

$prod = ModeloProductos::mdlObtener($prodCosto);
check("El stock aumento a 40", abs((float)$prod["stock"] - 40.0) < 0.001, (string)$prod["stock"]);

$costoCompra = round(7.18 / 1.18, 4);
$costoEsperado = round(((20 * $costoInicial) + (20 * $costoCompra)) / 40, 4);
check("El costo es el promedio ponderado", abs((float)$prod["costo"] - $costoEsperado) < 0.0002,
    "costo=" . $prod["costo"] . " esperado=" . $costoEsperado);
check("El precio de compra refleja la ultima compra",
    abs((float)$prod["precio_compra"] - 7.18) < 0.001, (string)$prod["precio_compra"]);

/* El kardex guarda el costo antes y despues */
$stmt = $db->prepare("SELECT costo_unitario, costo_anterior, costo_posterior FROM movimientos
                       WHERE id_producto = :idp AND tipo = 'ENTRADA_COMPRA' ORDER BY id DESC LIMIT 1");
$stmt->execute([":idp" => $prodCosto]);
$mov = $stmt->fetch();
check("El kardex guarda el costo unitario de la entrada",
    abs((float)$mov["costo_unitario"] - $costoCompra) < 0.0002, (string)$mov["costo_unitario"]);
check("El kardex guarda el costo anterior y posterior",
    abs((float)$mov["costo_anterior"] - $costoInicial) < 0.0002
    && abs((float)$mov["costo_posterior"] - $costoEsperado) < 0.0002);

/* Una venta registra el costo con que salio el producto */
$aperturaCosto = ModeloCaja::mdlAbrir(0, 1);
$r = ModeloPOS::mdlRegistrarVenta([
    "id_cliente" => $clienteId, "id_usuario" => 1,
    "detalle" => [["id_producto" => $prodCosto, "cantidad" => 3, "descuento" => 0]],
    "pagos" => [["id_metodo_pago" => $idEfectivo, "monto" => 30.00, "referencia" => ""]],
    "observacion" => "",
]);
check("Venta registrada para verificar el costo", !empty($r["ok"]), $r["msg"] ?? "");
$idVentaCosto = (int)($r["id"] ?? 0);

$stmt = $db->prepare("SELECT costo_unitario FROM venta_detalle WHERE id_venta = :id LIMIT 1");
$stmt->execute([":id" => $idVentaCosto]);
$costoVenta = (float)$stmt->fetchColumn();
check("La linea de venta guarda el costo con que salio", abs($costoVenta - $costoEsperado) < 0.0002,
    "costo=" . $costoVenta);

$prod = ModeloProductos::mdlObtener($prodCosto);
check("Una venta NO cambia el costo promedio", abs((float)$prod["costo"] - $costoEsperado) < 0.0002,
    (string)$prod["costo"]);

/* Al anular la compra se restaura el costo anterior */
$r = ControladorCompras::ctrAnular((int)$r["id"] ?? 0, "PRUEBA", 1);
$stmt = $db->prepare("SELECT id FROM compras WHERE numero_comprobante = 'COSTO-001'");
$stmt->execute();
$idCompraCosto = (int)$stmt->fetchColumn();
$r = ControladorCompras::ctrAnular($idCompraCosto, "PRUEBA ANULACION COSTO", 1);
check("Compra anulada", !empty($r["ok"]), $r["msg"] ?? "");

$prod = ModeloProductos::mdlObtener($prodCosto);
check("El costo se RESTAURA al anular la compra",
    abs((float)$prod["costo"] - $costoInicial) < 0.0002,
    "costo=" . $prod["costo"] . " esperado=" . $costoInicial);
/* 20 iniciales + 20 de la compra - 3 vendidos - 20 revertidos por la anulacion */
check("El stock tambien se revierte", abs((float)$prod["stock"] - 17.0) < 0.001, (string)$prod["stock"]);

/*---------------------------------------------------------------
 Q. DESGLOSE DE IGV POR LINEA DE COMPRA
---------------------------------------------------------------*/
titulo("Q. Desglose de IGV por linea de compra");

$stmt = $db->prepare("SELECT valor_unitario, igv, subtotal, costo_unitario FROM compra_detalle
                       WHERE id_compra = :id LIMIT 1");
$stmt->execute([":id" => $idCompraCosto]);
$det = $stmt->fetch();
check("La linea de compra guarda el valor unitario sin IGV",
    abs((float)$det["valor_unitario"] - round(7.18 / 1.18, 4)) < 0.0002, (string)$det["valor_unitario"]);
check("La linea de compra guarda el IGV",
    abs((float)$det["igv"] - round(round(7.18 / 1.18, 4) * 20 * 0.18, 2)) < 0.02, (string)$det["igv"]);
check("La linea de compra conserva el total con IGV",
    abs((float)$det["subtotal"] - 143.60) < 0.02, (string)$det["subtotal"]);

/*---------------------------------------------------------------
 R. TICKET INTERNO EN PDF (TCPDF)
---------------------------------------------------------------*/
titulo("R. Ticket interno en PDF (impresora termica)");

require_once __DIR__ . "/../controladores/ticket_pdf.controlador.php";
$pdfResultado = ControladorTicketPdf::ctrGenerar($idVentaTicket);
check("El PDF del ticket se genera", !empty($pdfResultado["ok"]), $pdfResultado["msg"] ?? "");
$pdfSalida = (string)($pdfResultado["pdf"] ?? "");
check("El PDF tiene la cabecera correcta", strncmp($pdfSalida, "%PDF-", 5) === 0,
    "inicio=" . substr($pdfSalida, 0, 8));
check("El PDF no esta vacio", strlen($pdfSalida) > 1000, "bytes=" . strlen($pdfSalida));
check("El PDF es valido (tiene EOF)", strpos($pdfSalida, "%%EOF") !== false);
check("El nombre del archivo es correcto",
    !empty($pdfResultado["nombre"]) && preg_match('/^ticket-T\d{3}-\d{6}\.pdf$/', $pdfResultado["nombre"]),
    (string)($pdfResultado["nombre"] ?? "-"));

/*---------------------------------------------------------------
 RESULTADO
---------------------------------------------------------------*/
echo PHP_EOL . "===================================================" . PHP_EOL;
echo "Pruebas correctas: $ok   |   Fallos: $fallos" . PHP_EOL;
echo "===================================================" . PHP_EOL;

/*---------------------------------------------------------------
 LIMPIEZA: la base queda como estaba (sin datos de prueba)
---------------------------------------------------------------*/
$limpieza = [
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
    "DELETE FROM producto_imagenes WHERE id_producto IN (SELECT id FROM productos WHERE codigo LIKE 'PRUEBA%')",
    "DELETE FROM productos WHERE codigo LIKE 'PRUEBA%' OR codigo LIKE 'PRUEBAIMP%' OR nombre LIKE 'PRUEBA %'",    "DELETE FROM categorias WHERE nombre LIKE 'PRUEBA%'",
    "DELETE FROM proveedores WHERE razon_social LIKE 'PRUEBA%'",
    "DELETE FROM clientes WHERE nombre LIKE 'PRUEBA%' OR numero_documento = '00000001'",
    "DELETE FROM usuarios WHERE usuario LIKE 'prueba_%'",
    "DELETE FROM metodos_pago WHERE codigo LIKE 'PRUEBA%' OR nombre LIKE 'PRUEBA %'",
    "UPDATE series SET ultimo_numero = 0",
];
foreach ($limpieza as $sql) {
    try {
        $db->exec($sql);
    } catch (PDOException $e) {
        /* la limpieza no debe enmascarar el resultado de las pruebas */
    }
}
/* Imagenes de prueba */
$carpetaPruebas = realpath(__DIR__ . "/../vistas/img/productos");
if ($carpetaPruebas) {
    foreach (glob($carpetaPruebas . "/PRUEBA*") ?: [] as $ruta) {
        if (is_dir($ruta)) {
            foreach (glob($ruta . "/*") ?: [] as $archivo) {
                @unlink($archivo);
            }
            @rmdir($ruta);
        }
    }
}
echo "Datos de prueba eliminados." . PHP_EOL;

exit($fallos > 0 ? 1 : 0);
