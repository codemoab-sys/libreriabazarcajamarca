<?php
$perfil = $_SESSION["perfil"] ?? "";
$nombre = $_SESSION["nombre"] ?? "";
$veCatalogo = tiene_acceso(["SuperAdministrador", "Administrador", "Almacen", "Ventas"]);
$veInventario = tiene_acceso(["SuperAdministrador", "Administrador", "Almacen"]);

$resumen = ["total" => 0, "activos" => 0, "inactivos" => 0, "bajo_stock" => 0, "valor_inventario" => 0];
if ($veCatalogo) {
    $resumen = ControladorProductos::ctrResumen();
}
$categorias = [];
if ($veCatalogo) {
    $categorias = ControladorCategorias::ctrListar(false, "");
}
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Inicio
            <small>LIBRERIA BAZAR CAJAMARCA E.I.R.L.</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Resumen</li>
        </ol>
    </section>

    <section class="content">

        <div class="callout callout-info">
            <h4>Bienvenido, <?= h($nombre) ?></h4>
            <p>Sesión iniciada con el perfil <strong><?= h($perfil) ?></strong>.</p>
        </div>

        <?php if ($veInventario): ?>
        <div class="row">
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner"><h3><?= (int)$resumen["total"] ?></h3><p>Productos en catálogo</p></div>
                    <div class="icon"><i class="fa fa-th"></i></div>
                    <a href="productos" class="small-box-footer">Ver productos <i class="fa fa-arrow-circle-right"></i></a>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-green">
                    <div class="inner"><h3><?= (int)$resumen["activos"] ?></h3><p>Productos activos</p></div>
                    <div class="icon"><i class="fa fa-check-circle"></i></div>
                    <a href="productos" class="small-box-footer">Ver productos <i class="fa fa-arrow-circle-right"></i></a>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-yellow">
                    <div class="inner"><h3><?= (int)$resumen["bajo_stock"] ?></h3><p>En stock mínimo</p></div>
                    <div class="icon"><i class="fa fa-exclamation-triangle"></i></div>
                    <a href="productos" class="small-box-footer">Revisar <i class="fa fa-arrow-circle-right"></i></a>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-red">
                    <div class="inner">
                        <h3>S/ <?= number_format((float)$resumen["valor_inventario"], 2) ?></h3>
                        <p>Valor del inventario</p>
                    </div>
                    <div class="icon"><i class="fa fa-money"></i></div>
                    <a href="productos" class="small-box-footer">Ver productos <i class="fa fa-arrow-circle-right"></i></a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="row">
            <?php if ($veCatalogo): ?>
            <div class="col-md-6">
                <div class="box">
                    <div class="box-header with-border">
                        <h3 class="box-title">Categorías</h3>
                    </div>
                    <div class="box-body">
                        <?php if (empty($categorias)): ?>
                        <p class="text-muted">Todavía no hay categorías registradas.</p>
                        <?php else: ?>
                        <ul class="list-unstyled">
                            <?php foreach (array_slice($categorias, 0, 10) as $c): ?>
                            <li style="padding:4px 0; border-bottom:1px solid #f4f4f4">
                                <?= h($c["nombre"]) ?>
                                <span class="label label-info pull-right"><?= (int)$c["total_productos"] ?></span>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    </div>
                    <div class="box-footer">
                        <a href="categorias">Administrar categorías</a>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="col-md-6">
                <div class="box">
                    <div class="box-header with-border">
                        <h3 class="box-title">Accesos rápidos</h3>
                    </div>
                    <div class="box-body">
                        <div class="list-group">
                            <?php if ($veCatalogo): ?>
                            <a href="productos" class="list-group-item"><i class="fa fa-th"></i> Catálogo de productos</a>
                            <?php endif; ?>
                            <?php if (tiene_acceso(["SuperAdministrador", "Administrador"])): ?>
                            <a href="categorias" class="list-group-item"><i class="fa fa-sort"></i> Administrar categorías</a>
                            <?php endif; ?>
                            <a href="salir" class="list-group-item"><i class="fa fa-sign-out"></i> Cerrar sesión</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </section>
</div>
