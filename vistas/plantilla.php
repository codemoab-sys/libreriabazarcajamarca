<?php

require_once __DIR__ . "/../modelo/sesion.php";
iniciarSesionSegura();

$isLoggedIn = isset($_SESSION["iniciarSesion"]) && $_SESSION["iniciarSesion"] == "ok";

/*=============================================
RUTAS PERMITIDAS Y CONTROL DE ACCESO POR ROL

El control se aplica ANTES de enviar cualquier salida HTML: de lo
contrario la redireccion (header) ya no seria posible.

Los roles coinciden con los de los endpoints AJAX del modulo y con
los del menu lateral.
=============================================*/

$rutasPermitidas = [
    "login" => ["*"],
    "salir" => ["*"],
    "principal" => ["*"],
    "productos" => ["SuperAdministrador", "Administrador", "Almacen"],
    "importar_productos" => ["SuperAdministrador", "Administrador", "Almacen"],
    "categorias" => ["SuperAdministrador", "Administrador"],
    "clientes" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"],
    "proveedores" => ["SuperAdministrador", "Administrador", "Almacen"],
    "caja" => ["SuperAdministrador", "Administrador", "Caja"],
    "compras" => ["SuperAdministrador", "Administrador", "Almacen"],
    "nueva_compra" => ["SuperAdministrador", "Administrador", "Almacen"],
    "inventario" => ["SuperAdministrador", "Administrador", "Almacen"],
    "pos" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"],
    "historial_ventas" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"],
    "ticket" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"],
    "ticket_pdf" => ["SuperAdministrador", "Administrador", "Ventas", "Caja"],
    "configuracion" => ["SuperAdministrador", "Administrador"],
    "reportes" => ["SuperAdministrador", "Administrador", "Almacen", "Caja"],
    "comprobantes" => ["SuperAdministrador", "Administrador", "Caja", "Ventas"],
    "usuarios" => ["*"],
    "metodos_pago" => ["SuperAdministrador"],
    "auditoria" => ["SuperAdministrador"],
];

$rutaActual = (string)($_GET["ruta"] ?? "");
$faviconConfigurado = ControladorConfiguracion::ctrRutaImagenMarca("favicon");
$faviconHref = $faviconConfigurado !== "" ? $faviconConfigurado : "favicon.ico";
$faviconVersion = is_file(__DIR__ . "/../" . $faviconHref)
    ? (string)filemtime(__DIR__ . "/../" . $faviconHref) : "";

/* El acceso público al PDF solo se autoriza con el token aleatorio del ticket. */
if ($rutaActual === "ticket_compartir") {
    include "modulos/ticket_compartir.php";
    exit;
}

if ($rutaActual !== "" && isset($rutasPermitidas[$rutaActual])) {
    $rolesRuta = $rutasPermitidas[$rutaActual];
    if ($rolesRuta !== ["*"]) {
        requerirPerfil($rolesRuta);
    }
}

/* Las vistas que devuelven un archivo (PDF) se sirven sin la plantilla HTML. */
if ($rutaActual === "ticket_pdf") {
    include "modulos/ticket_pdf.php";
    exit;
}

?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>LIBRERIA BAZAR CAJAMARCA E.I.R.L. - Sistema de Gesti&oacute;n</title>
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
    <link rel="icon" href="<?= h($faviconHref) ?><?= $faviconVersion !== "" ? "?v=" . h($faviconVersion) : "" ?>">

    <link rel="stylesheet" href="<?= versionarRecurso('vistas/bower_components/bootstrap/dist/css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/bower_components/font-awesome/css/font-awesome.min.css') ?>">
    <script src="<?= versionarRecurso('vistas/bower_components/jquery/dist/jquery.min.js') ?>"></script>

    <?php if ($isLoggedIn): ?>
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/bower_components/Ionicons/css/ionicons.min.css') ?>">
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/dist/css/AdminLTE.min.css') ?>">
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/dist/css/skins/_all-skins.min.css') ?>">
    <script>
        try {
            document.documentElement.setAttribute('data-theme', localStorage.getItem('libreria-theme') || 'light');
        } catch (error) {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/bower_components/select2/dist/css/select2.min.css') ?>">
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/css/tema.css') ?>">
    <?php endif; ?>

    <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,600,700,300italic,400italic,600italic">

    <?php if (!$isLoggedIn): ?>
    <link rel="stylesheet" href="<?= versionarRecurso('vistas/css/login.css') ?>">
    <?php endif; ?>
</head>

<body class="<?= $isLoggedIn ? 'hold-transition skin-green sidebar-mini fixed' . ($rutaActual === 'pos' ? ' sidebar-collapse' : '') : 'login-page' ?>">

    <?php if ($isLoggedIn): ?>
    <style>
      .fixed .sidebar {
        max-height: calc(100vh - 50px) !important;
        overflow-y: auto !important;
      }
      .fixed .sidebar::-webkit-scrollbar {
        width: 8px !important;
      }
      .fixed .sidebar::-webkit-scrollbar-track {
        background: rgba(0, 0, 0, 0.25) !important;
      }
      .fixed .sidebar::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.55) !important;
        border-radius: 4px !important;
      }
      .fixed .sidebar::-webkit-scrollbar-thumb:hover {
        background: rgba(255, 255, 255, 0.8) !important;
      }
      .fixed .sidebar {
        scrollbar-color: rgba(255, 255, 255, 0.55) rgba(0, 0, 0, 0.25) !important;
        scrollbar-width: thin !important;
      }
      .dt-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
      }
      .dt-toolbar .dataTables_length,
      .dt-toolbar .dt-buttons,
      .dt-toolbar .dataTables_filter {
        margin: 4px 0;
      }
      .dt-toolbar .dataTables_filter {
        margin-left: auto;
      }
      .dt-toolbar .dataTables_filter input {
        margin-left: 4px;
      }
      .dt-button-collection {
        position: fixed !important;
        top: 50% !important;
        left: 50% !important;
        transform: translate(-50%, -50%) !important;
        z-index: 99999 !important;
        background: #fff;
        border: 1px solid #ddd;
        border-radius: 4px;
        padding: 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,.15);
        min-width: 200px;
      }
      .dt-button-collection .dt-button {
        display: block;
        width: 100%;
        padding: 6px 12px;
        text-align: left;
        background: none;
        border: none;
        cursor: pointer;
      }
      .dt-button-collection .dt-button:hover {
        background: #f0f0f0;
      }
      .dt-button-collection .dt-button.active {
        font-weight: bold;
      }
      div.dt-button-background {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        width: 100% !important;
        height: 100% !important;
        background: rgba(0,0,0,.5) !important;
        z-index: 99998 !important;
      }
    </style>
    <script>
      // El menú usa scroll nativo; se anula slimScroll (AdminLTE lo reinicia al cargar/redimensionar)
      (function () {
        if (!$.fn.slimScroll) { return; }
        var original = $.fn.slimScroll;
        var limpiar = function () {
          original.call($('.sidebar'), { destroy: true });
          $('.sidebar').css({ overflow: '', height: '' });
        };
        $.fn.slimScroll = function () { return this; };
        $(limpiar);
        $(window).on('load', limpiar);
      })();
    </script>
    <div class="wrapper">

        <?php include "modulos/cabecera.php"; ?>
        <?php include "modulos/menu.php"; ?>

        <?php if (isset($_GET["ruta"])): ?>
            <?php if (isset($rutasPermitidas[$rutaActual])): ?>
                <?php include "modulos/" . $rutaActual . ".php"; ?>
            <?php endif; ?>
        <?php else: ?>
            <?php include "modulos/principal.php"; ?>
        <?php endif; ?>

        <?php if ($rutaActual !== "pos") include "modulos/footer.php"; ?>

    </div>
    <script>
        $('.content-wrapper .table').each(function () {
            if (!$(this).closest('.table-responsive').length) {
                $(this).wrap('<div class="table-responsive"></div>');
            }
        });
    </script>
    <?php else: ?>
    <?php include "modulos/login.php"; ?>
    <?php endif; ?>











    <?php if ($isLoggedIn): ?>
    <script src="<?= versionarRecurso('vistas/bower_components/bootstrap/dist/js/bootstrap.min.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/bower_components/jquery-slimscroll/jquery.slimscroll.min.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/bower_components/fastclick/lib/fastclick.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/dist/js/adminlte.min.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/bower_components/select2/dist/js/select2.full.min.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/util.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/nuevo_producto.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/tema.js') ?>"></script>
    <script>
        window.CSRF_TOKEN = <?= json_encode(function_exists('tokenCSRF') ? tokenCSRF() : '') ?>;
        window.ID_USUARIO = <?= json_encode((int)($_SESSION["id"] ?? 0)) ?>;
        window.tienePerfilAdmin = <?= json_encode(tiene_acceso(["SuperAdministrador", "Administrador"])) ?>;
        window.IGV_PORCENTAJE = <?= json_encode(function_exists('porcentajeIgv') ? porcentajeIgv() : 18.00) ?>;
        window.IGV_FACTOR = <?= json_encode(function_exists('factorIgv') ? factorIgv() : 1.18) ?>;
    </script>
    <script src="<?= versionarRecurso('vistas/js/categorias.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/productos.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/consulta_documento.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/clientes.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/proveedores.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/caja.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/compras.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/inventario.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/pos.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/historial_ventas.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/ticket.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/configuracion.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/reportes.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/comprobantes.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/usuarios.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/metodos_pago.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/auditoria.js') ?>"></script>
    <script src="<?= versionarRecurso('vistas/js/importar_productos.js') ?>"></script>
    <?php else: ?>
    <script src="<?= versionarRecurso('vistas/js/login.js') ?>"></script>
    <?php endif; ?>

</body>

</html>
