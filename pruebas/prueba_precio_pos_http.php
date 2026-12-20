<?php
/**
 * Prueba end-to-end por HTTP del precio editable en el POS.
 *
 * Verifica que el servidor (no el navegador) sea la ultima palabra:
 *   A) Admin vende por encima del catalogo  -> aceptado y grabado
 *   B) Admin vende por debajo del costo    -> rechazado
 *   C) Perfil Ventas modifica el precio     -> rechazado
 *
 * Uso: php pruebas/prueba_precio_pos_http.php
 */

error_reporting(E_ALL);
ini_set("display_errors", "1");

$raiz = dirname(__DIR__);
$php = PHP_BINARY;
$puerto = 8123;
$base = "http://127.0.0.1:" . $puerto;
$cookie = tempnam(sys_get_temp_dir(), "pos_cookie");

require_once $raiz . "/modelo/config.php";
require_once $raiz . "/modelo/util.php";
require_once $raiz . "/modelo/conexion.php";

$fallas = 0;
$correctas = 0;

function ok($texto)
{
    global $correctas;
    $correctas++;
    echo "  [OK]   $texto\n";
}

function fallo($texto)
{
    global $fallas;
    $fallas++;
    echo "  [FAIL] $texto\n";
}

function assertTrue($cond, $texto)
{
    $cond ? ok($texto) : fallo($texto);
}

/* ---------- servidor de prueba ---------- */
$router = "C:\\Users\\moabc\\AppData\\Local\\Temp\\opencode\\router.php";
if (!is_file($router)) {
    echo "No se encontro el router: $router\n";
    exit(1);
}

$descriptors = [1 => ["pipe", "w"], 2 => ["pipe", "w"]];
$proc = proc_open(
    escapeshellarg($php) . " -S 127.0.0.1:$puerto -t " . escapeshellarg($raiz) . " " . escapeshellarg($router),
    $descriptors,
    $pipes,
    $raiz
);
if (!is_resource($proc)) {
    echo "No se pudo iniciar el servidor.\n";
    exit(1);
}

register_shutdown_function(function () use ($proc, $cookie) {
    $estado = proc_get_status($proc);
    if (!empty($estado["running"])) {
        proc_terminate($proc);
    }
    if (is_file($cookie)) {
        @unlink($cookie);
    }
});

/* esperar a que responda */
$disponible = false;
for ($i = 0; $i < 40; $i++) {
    usleep(250000);
    $ch = curl_init($base . "/principal");
    curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
    curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($codigo > 0) {
        $disponible = true;
        break;
    }
}
if (!$disponible) {
    echo "El servidor no respondio.\n";
    exit(1);
}

/* ---------- helpers cURL ---------- */
function pedir($url, $post = null, $token = null)
{
    global $cookie;
    $ch = curl_init($url);
    $opciones = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => false,
    ];
    if ($post !== null) {
        $opciones[CURLOPT_POST] = true;
        $opciones[CURLOPT_POSTFIELDS] = http_build_query($post);
        $opciones[CURLOPT_HTTPHEADER] = ["X-Requested-With: XMLHttpRequest"];
    }
    if ($token !== null) {
        $opciones[CURLOPT_HTTPHEADER][] = "X-CSRF-Token: " . $token;
    }
    curl_setopt_array($ch, $opciones);
    $body = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ["codigo" => $codigo, "body" => (string)$body];
}

function jsonDe($respuesta)
{
    $datos = json_decode($respuesta["body"], true);
    return is_array($datos) ? $datos : null;
}

function login($usuario, $password)
{
    return jsonDe(pedir($GLOBALS["base"] . "/ajax/login.ajax.php", [
        "usuario" => $usuario,
        "password" => $password,
    ]));
}

function csrfDePos()
{
    global $base;
    $r = pedir($base . "/pos");
    if (preg_match('/window\.CSRF_TOKEN\s*=\s*"([^"]+)"/', $r["body"], $m)) {
        return $m[1];
    }
    return null;
}

function ventaPendiente()
{
    $db = Conexion::conectar();
    $fila = $db->query("SELECT id, codigo FROM ventas ORDER BY id DESC LIMIT 1")->fetch();
    return $fila ?: null;
}

function detalleDe($idVenta)
{
    $db = Conexion::conectar();
    $stmt = $db->prepare("SELECT id_producto, precio_unitario, cantidad FROM venta_detalle WHERE id_venta = ?");
    $stmt->execute([$idVenta]);
    return $stmt->fetchAll() ?: [];
}

echo "== Preparacion ==\n";

$db = Conexion::conectar();

/* producto con costo > 0 y stock */
$productos = $db->query(
    "SELECT id, nombre, precio_venta, costo, stock FROM productos
     WHERE estado = 1 AND stock > 0 AND costo > 0 ORDER BY id LIMIT 1"
)->fetchAll();
if (!count($productos)) {
    echo "  [FAIL] No hay productos con costo y stock para la prueba.\n";
    exit(1);
}
$producto = $productos[0];
$catalogo = round((float)$producto["precio_venta"], 2);
$costoIgv = round((float)$producto["costo"] * 1.18, 2);
ok("Producto de prueba: " . $producto["nombre"] . " (catalogo S/ " . number_format($catalogo, 2)
    . ", costo S/ " . number_format($costoIgv, 2) . ")");

$cliente = $db->query("SELECT id FROM clientes WHERE estado = 1 ORDER BY id LIMIT 1")->fetch();
if (!$cliente) {
    echo "  [FAIL] No hay clientes activos.\n";
    exit(1);
}

$metodo = $db->query("SELECT id FROM metodos_pago WHERE activo = 1 AND es_efectivo = 1 ORDER BY id LIMIT 1")->fetch();
if (!$metodo) {
    echo "  [FAIL] No hay metodo de pago en efectivo.\n";
    exit(1);
}

$caja = $db->query("SELECT id FROM caja_aperturas WHERE estado = 'ABIERTA' ORDER BY id DESC LIMIT 1")->fetch();
assertTrue((bool)$caja, "Hay una caja abierta" . ($caja ? " (id=" . $caja["id"] . ")" : ""));

/* usuario de prueba con perfil Ventas */
$usuarioPrueba = "prueba_pos_precio";
$db->exec("DELETE FROM usuarios WHERE usuario = '" . $usuarioPrueba . "'");
$stmt = $db->prepare("INSERT INTO usuarios (nombre, usuario, password, perfil, estado, fecha)
                      VALUES (?, ?, ?, 'Ventas', 1, NOW())");
$stmt->execute(["Usuario Prueba Precio", $usuarioPrueba, hashPassword("clave123")]);
$idUsuarioPrueba = (int)$db->lastInsertId();
ok("Usuario de prueba 'Ventas' creado (id=$idUsuarioPrueba)");

register_shutdown_function(function () use ($db, $idUsuarioPrueba) {
    try {
        /* Las FK de ventas/caja/movimientos apuntan a usuarios:
           se reasignan a admin antes de borrar el usuario de prueba. */
        foreach (["ventas", "caja_aperturas", "movimientos"] as $tabla) {
            $db->exec("UPDATE {$tabla} SET id_usuario = 1 WHERE id_usuario = " . (int)$idUsuarioPrueba);
        }
        $db->exec("DELETE FROM auditoria WHERE id_usuario = " . (int)$idUsuarioPrueba);
        $db->prepare("DELETE FROM usuarios WHERE id = ?")->execute([$idUsuarioPrueba]);
    } catch (Exception $e) {
        /* silencioso: limpieza best effort */
    }
});

/* ---------- A: admin modifica el precio hacia arriba ---------- */
echo "\n== A. Admin vende por encima del catalogo (debe aceptarse) ==\n";

$sesion = login("admin", "admin123");
assertTrue(!empty($sesion["ok"]), "Login de SuperAdministrador");
$token = csrfDePos();
assertTrue($token !== null, "Token CSRF obtenido");

$precioModificado = $catalogo + 1.5;
$nonce = "http" . substr(md5(uniqid("", true)), 0, 12);

$ventaA = jsonDe(pedir($base . "/ajax/pos.ajax.php", [
    "accion" => "registrar",
    "nonce" => $nonce,
    "_token" => $token,
    "id_cliente" => $cliente["id"],
    "detalle" => json_encode([[
        "id_producto" => $producto["id"],
        "cantidad" => 1,
        "precio" => $precioModificado,
        "descuento" => 0,
    ]]),
    "pagos" => json_encode([[
        "id_metodo_pago" => $metodo["id"],
        "monto" => $precioModificado,
        "referencia" => "",
    ]]),
    "observacion" => "Prueba precio editable",
]));

assertTrue(!empty($ventaA["ok"]), "La venta con precio modificado fue aceptada"
    . (empty($ventaA["ok"]) ? " (" . ($ventaA["msg"] ?? "sin mensaje") . ")" : ""));

if (!empty($ventaA["ok"])) {
    $filas = detalleDe($ventaA["id"]);
    $grabado = count($filas) ? (float)$filas[0]["precio_unitario"] : null;
    assertTrue($grabado !== null && abs($grabado - $precioModificado) < 0.005,
        "El precio modificado quedo grabado en la venta (S/ " . number_format((float)$grabado, 2) . ")");

    $auditoria = $db->query("SELECT COUNT(*) c FROM auditoria
                             WHERE accion = 'VENTA_REGISTRAR' AND registro_id = " . (int)$ventaA["id"] . "
                             AND detalle LIKE '%precios_modificados%'")->fetch();
    assertTrue((int)$auditoria["c"] > 0, "El ajuste de precio quedo registrado en auditoria");

    /* anular para restaurar stock y caja */
    $anulaA = jsonDe(pedir($base . "/ajax/pos.ajax.php", [
        "accion" => "anular",
        "_token" => $token,
        "id" => $ventaA["id"],
        "motivo" => "Fin de prueba de precio",
    ]));
    assertTrue(!empty($anulaA["ok"]), "La venta de prueba fue anulada (stock y caja restaurados)");
}

/* ---------- B: admin vende por debajo del costo ---------- */
echo "\n== B. Admin vende por debajo del costo (debe rechazarse) ==\n";

$nonceB = "http" . substr(md5(uniqid("", true)), 0, 12);
$ventaB = jsonDe(pedir($base . "/ajax/pos.ajax.php", [
    "accion" => "registrar",
    "nonce" => $nonceB,
    "_token" => $token,
    "id_cliente" => $cliente["id"],
    "detalle" => json_encode([[
        "id_producto" => $producto["id"],
        "cantidad" => 1,
        "precio" => 0.01,
        "descuento" => 0,
    ]]),
    "pagos" => json_encode([[
        "id_metodo_pago" => $metodo["id"],
        "monto" => 0.01,
        "referencia" => "",
    ]]),
    "observacion" => "Prueba precio bajo costo",
]));

assertTrue(empty($ventaB["ok"]), "El precio bajo costo fue rechazado");
assertTrue(isset($ventaB["msg"]) && stripos($ventaB["msg"], "costo") !== false,
    "El mensaje indica el motivo (costo): " . ($ventaB["msg"] ?? "sin mensaje"));

/* ---------- C: perfil Ventas no puede modificar el precio ---------- */
echo "\n== C. Perfil Ventas modifica el precio (debe rechazarse) ==\n";

$sesionC = login($usuarioPrueba, "clave123");
assertTrue(!empty($sesionC["ok"]), "Login del usuario de prueba (perfil Ventas)");

$tokenC = csrfDePos();
assertTrue($tokenC !== null, "Token CSRF del usuario Ventas");

$nonceC = "http" . substr(md5(uniqid("", true)), 0, 12);
$ventaC = jsonDe(pedir($base . "/ajax/pos.ajax.php", [
    "accion" => "registrar",
    "nonce" => $nonceC,
    "_token" => $tokenC,
    "id_cliente" => $cliente["id"],
    "detalle" => json_encode([[
        "id_producto" => $producto["id"],
        "cantidad" => 1,
        "precio" => $catalogo + 2,
        "descuento" => 0,
    ]]),
    "pagos" => json_encode([[
        "id_metodo_pago" => $metodo["id"],
        "monto" => $catalogo + 2,
        "referencia" => "",
    ]]),
    "observacion" => "Prueba sin permiso",
]));

assertTrue(empty($ventaC["ok"]), "La modificacion de precio sin permiso fue rechazada");
assertTrue(isset($ventaC["msg"]) && stripos($ventaC["msg"], "permisos") !== false,
    "El mensaje indica falta de permiso: " . ($ventaC["msg"] ?? "sin mensaje"));

/* Ventas si puede vender al precio del catalogo */
$nonceD = "http" . substr(md5(uniqid("", true)), 0, 12);
$ventaD = jsonDe(pedir($base . "/ajax/pos.ajax.php", [
    "accion" => "registrar",
    "nonce" => $nonceD,
    "_token" => $tokenC,
    "id_cliente" => $cliente["id"],
    "detalle" => json_encode([[
        "id_producto" => $producto["id"],
        "cantidad" => 1,
        "precio" => $catalogo,
        "descuento" => 0,
    ]]),
    "pagos" => json_encode([[
        "id_metodo_pago" => $metodo["id"],
        "monto" => $catalogo,
        "referencia" => "",
    ]]),
    "observacion" => "Prueba precio de catalogo",
]));
assertTrue(!empty($ventaD["ok"]), "El perfil Ventas si puede vender al precio del catalogo");

if (!empty($ventaD["ok"])) {
    /* anular con el admin para dejar todo limpio */
    login("admin", "admin123");
    $token2 = csrfDePos();
    $anulaD = jsonDe(pedir($base . "/ajax/pos.ajax.php", [
        "accion" => "anular",
        "_token" => $token2,
        "id" => $ventaD["id"],
        "motivo" => "Fin de prueba de precio",
    ]));
    assertTrue(!empty($anulaD["ok"]), "La venta del perfil Ventas fue anulada");
}

/* ---------- resultado ---------- */
echo "\n===================================================\n";
echo "Pruebas correctas: $correctas   |   Fallos: $fallas\n";
echo "===================================================\n";
exit($fallas ? 1 : 0);
