<?php
$bajoStock = 0;
if (tiene_acceso(["SuperAdministrador", "Administrador", "Almacen"])) {
    $resumen = ControladorProductos::ctrResumen();
    $bajoStock = (int)$resumen["bajo_stock"];
}
$perfil = $_SESSION["perfil"] ?? "";
$foto = $_SESSION["foto"] ?? "vistas/img/usuarios/default/anonymous.png";
$nombre = $_SESSION["nombre"] ?? "";
$logoMarca = ControladorConfiguracion::ctrRutaImagenMarca("logo");
?>

<header class="main-header">
  <a href="principal" class="logo marca-header">
    <span class="logo-mini">
      <?php if ($logoMarca !== ""): ?>
      <img src="<?= versionarRecurso($logoMarca) ?>" alt="Logo" style="max-width:44px;max-height:40px">
      <?php else: ?>
      <b>LBC</b>
      <?php endif; ?>
    </span>
    <span class="logo-lg">
      <?php if ($logoMarca !== ""): ?>
      <img src="<?= versionarRecurso($logoMarca) ?>" alt="Logo" style="max-width:56px;max-height:44px">
      <?php else: ?>
      <b class="logo-inicial">LBC</b>
      <?php endif; ?>
      <span class="marca-texto">LIBRERIA BAZAR<small>CAJAMARCA E.I.R.L.</small></span>
    </span>
  </a>

  <nav class="navbar navbar-static-top">
    <a href="#" class="sidebar-toggle" data-toggle="push-menu" role="button">
      <span class="sr-only">Toggle navigation</span>
      <span class="icon-bar"></span>
      <span class="icon-bar"></span>
      <span class="icon-bar"></span>
    </a>

    <div class="navbar-custom-menu">
      <ul class="nav navbar-nav">

        <li>
          <a href="#" id="btnConfigLetra" role="button" aria-label="Tamaño de letra" title="Tamaño de letra">
            <i class="fa fa-text-height" aria-hidden="true"></i>
            <span class="visible-xs-inline"> Letra</span>
          </a>
        </li>

        <li>
          <a href="#" id="cambiarTema" role="button" aria-label="Cambiar a modo oscuro" title="Cambiar tema">
            <i class="fa fa-moon-o" aria-hidden="true"></i>
            <span class="visible-xs-inline"> Modo oscuro</span>
          </a>
        </li>

        <?php if ($bajoStock > 0): ?>
        <li class="dropdown notifications-menu">
          <a href="productos" title="Productos con stock en el mínimo">
            <i class="fa fa-bell-o"></i>
            <span class="label label-warning"><?= $bajoStock ?></span>
          </a>
        </li>
        <?php endif; ?>

        <li class="dropdown user user-menu">
          <a href="principal" class="dropdown-toggle" data-toggle="dropdown">
            <img src="<?= versionarRecurso($foto) ?>" class="user-image" alt="User Image">
            <span class="hidden-xs"><?= h($nombre) ?></span>
          </a>
          <ul class="dropdown-menu">
            <li class="user-header">
              <img src="<?= versionarRecurso($foto) ?>" class="img-circle" alt="User Image">
              <p><?= h($nombre) ?>
                <small><?= h($perfil) ?></small>
              </p>
            </li>
            <li class="user-footer">
              <div class="pull-left">
                <a href="principal" class="btn btn-default btn-flat">Inicio</a>
              </div>
              <div class="pull-right">
                <a href="salir" class="btn btn-default btn-flat">Salir</a>
              </div>
            </li>
            <li>
              <a href="usuarios"><i class="fa fa-user-circle"></i> Mi cuenta / cambiar contraseña</a>
            </li>
          </ul>
        </li>

      </ul>
    </div>
  </nav>
</header>

<!--=====================================
MODAL: TAMAÑO DE LETRA (aplica a todos los módulos)
======================================-->
<div id="modalTamanoLetra" class="modal fade" role="dialog">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header" style="background:#3c8dbc;color:#fff">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title"><i class="fa fa-text-height"></i> Tamaño de letra</h4>
            </div>
            <div class="modal-body">
                <p class="text-muted text-center" style="margin-top:-5px">
                    Elige el tamaño de letra de todo el sistema.
                </p>
                <button type="button" class="btn btn-default btn-lg btn-block" id="btnLetraNormal">
                    <i class="fa fa-font"></i> Tamaño normal
                </button>
                <button type="button" class="btn btn-primary btn-lg btn-block" id="btnLetraGrandeGlobal"
                    style="margin-top:8px">
                    <i class="fa fa-text-height"></i> Agrandar letra (+2px)
                </button>
                <p class="text-center text-muted" id="estadoLetraActual" style="margin:12px 0 0">
                    Actual: tamaño normal
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
