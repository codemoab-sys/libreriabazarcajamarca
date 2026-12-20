<?php
$metadatos = ControladorReportes::ctrMetadatos();
$reportes = $metadatos["reportes"];
$puedeResumen = tiene_acceso(["SuperAdministrador", "Administrador"]);
$hayReportes = count($reportes) > 0;
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Reportes
            <small>Ventas, compras, caja e inventario</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Reportes</li>
        </ol>
    </section>

    <section class="content">

        <?php if (!$hayReportes): ?>
        <div class="callout callout-warning">
            <h4>Sin permisos</h4>
            <p>Tu perfil no tiene acceso a los reportes del sistema.</p>
        </div>
        <?php endif; ?>

        <?php if ($puedeResumen && $hayReportes): ?>
        <!--=====================================
        KPI DEL PERIODO
        ======================================-->
        <div class="row" id="kpisReportes">
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner"><h3 id="kpiVentas">0</h3><p>Ventas</p></div>
                    <div class="icon"><i class="fa fa-shopping-cart"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-green">
                    <div class="inner"><h3 id="kpiTotal">S/ 0.00</h3><p>Total vendido</p></div>
                    <div class="icon"><i class="fa fa-money"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-yellow">
                    <div class="inner"><h3 id="kpiTicket">S/ 0.00</h3><p>Ticket promedio</p></div>
                    <div class="icon"><i class="fa fa-receipt"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-teal">
                    <div class="inner"><h3 id="kpiIgv">S/ 0.00</h3><p>IGV cobrado</p></div>
                    <div class="icon"><i class="fa fa-percent"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-maroon">
                    <div class="inner"><h3 id="kpiUtilidad">S/ 0.00</h3><p>Utilidad bruta</p></div>
                    <div class="icon"><i class="fa fa-line-chart"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-red">
                    <div class="inner"><h3 id="kpiAnuladas">0</h3><p>Anuladas</p></div>
                    <div class="icon"><i class="fa fa-ban"></i></div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($hayReportes): ?>
        <!--=====================================
        FILTROS
        ======================================-->
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-filter"></i> Filtros</h3>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>Reporte</label>
                            <select id="selReporte" class="form-control">
                                <?php foreach ($reportes as $nombre => $def): ?>
                                <option value="<?= h($nombre) ?>"
                                    data-fechas="<?= $def["fechas"] ? "1" : "0" ?>"
                                    data-filtros="<?= h(json_encode($def["filtros"])) ?>">
                                    <?= h($def["titulo"]) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="help-block" id="descReporte"></span>
                        </div>
                    </div>
                    <div class="col-md-2" id="grupoFechaDesde">
                        <div class="form-group">
                            <label>Desde</label>
                            <input type="date" id="fechaDesde" class="form-control" value="<?= h($metadatos["fecha_desde"]) ?>">
                        </div>
                    </div>
                    <div class="col-md-2" id="grupoFechaHasta">
                        <div class="form-group">
                            <label>Hasta</label>
                            <input type="date" id="fechaHasta" class="form-control" value="<?= h($metadatos["fecha_hasta"]) ?>">
                        </div>
                    </div>
                    <div class="col-md-2" id="grupoUsuario" style="display:none">
                        <div class="form-group">
                            <label>Usuario</label>
                            <select id="selUsuario" class="form-control">
                                <option value="">Todos</option>
                                <?php foreach ($metadatos["usuarios"] as $u): ?>
                                <option value="<?= (int)$u["id"] ?>"><?= h($u["nombre"]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2" id="grupoProveedor" style="display:none">
                        <div class="form-group">
                            <label>Proveedor</label>
                            <select id="selProveedor" class="form-control">
                                <option value="">Todos</option>
                                <?php foreach ($metadatos["proveedores"] as $p): ?>
                                <option value="<?= (int)$p["id"] ?>"><?= h($p["razon_social"]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="box-footer">
                <button type="button" class="btn btn-primary" id="btnGenerar">
                    <i class="fa fa-bar-chart"></i> Generar reporte
                </button>
                <button type="button" class="btn btn-default" id="btnImprimir" disabled>
                    <i class="fa fa-print"></i> Imprimir
                </button>
                <span class="text-muted pull-right" id="infoReporte"></span>
            </div>
        </div>

        <!--=====================================
        RESULTADOS
        ======================================-->
        <div class="box box-default" id="cajaResultados">
            <div class="box-header with-border">
                <h3 class="box-title" id="tituloResultado">Resultados</h3>
            </div>
            <div class="box-body table-responsive">
                <div id="estadoReporte" class="text-muted">Selecciona un reporte y pulsa "Generar reporte".</div>
                <table class="table table-bordered table-striped" id="tablaReporte" style="display:none">
                    <thead id="theadReporte"></thead>
                    <tbody id="tbodyReporte"></tbody>
                    <tfoot id="tfootReporte"></tfoot>
                </table>
            </div>
        </div>
        <?php endif; ?>

    </section>
</div>
