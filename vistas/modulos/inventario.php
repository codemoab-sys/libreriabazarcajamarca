<?php
$puedeOperar = tiene_acceso(["SuperAdministrador", "Administrador", "Almacen"]);
$resumen = ControladorInventario::ctrResumen();
$categorias = ControladorCategorias::ctrListar(true);
$tipos = ControladorInventario::ctrTipos()["tipos"];
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Inventario
            <small>Existencias, alertas y kardex de movimientos</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Inventario</li>
        </ol>
    </section>

    <section class="content">

        <?php if (!$puedeOperar): ?>
        <div class="callout callout-warning">
            <h4>Sin permisos</h4>
            <p>Tu perfil no tiene acceso al inventario.</p>
        </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner">
                        <h3 id="kpiProductos"><?= (int)($resumen["productos"] ?? 0) ?></h3>
                        <p>Productos</p>
                    </div>
                    <div class="icon"><i class="fa fa-cubes"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-yellow">
                    <div class="inner">
                        <h3 id="kpiBajoStock"><?= (int)($resumen["bajo_stock"] ?? 0) ?></h3>
                        <p>En stock mínimo</p>
                    </div>
                    <div class="icon"><i class="fa fa-exclamation-triangle"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-red">
                    <div class="inner">
                        <h3 id="kpiSinStock"><?= (int)($resumen["sin_stock"] ?? 0) ?></h3>
                        <p>Sin existencias</p>
                    </div>
                    <div class="icon"><i class="fa fa-ban"></i></div>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 col-xs-6">
                <div class="small-box bg-purple">
                    <div class="inner">
                        <h3 id="kpiDeben"><?= (int)($resumen["deben"] ?? 0) ?></h3>
                        <p>En negativo (deben)</p>
                    </div>
                    <div class="icon"><i class="fa fa-user-times"></i></div>
                </div>
            </div>
            <div class="col-md-4 col-sm-4 col-xs-6">
                <div class="small-box bg-green">
                    <div class="inner">
                        <h3 id="kpiValorizado">S/ <?= number_format((float)($resumen["valorizado"] ?? 0), 2) ?></h3>
                        <p>Inventario valorizado</p>
                    </div>
                    <div class="icon"><i class="fa fa-dollar"></i></div>
                </div>
            </div>
        </div>

        <div class="nav-tabs-custom">
            <ul class="nav nav-tabs pull-right">
                <li class="active"><a href="#tabExistencias" data-toggle="tab">Existencias</a></li>
                <li><a href="#tabKardex" data-toggle="tab">Kardex</a></li>
                <li class="pull-left header"><i class="fa fa-cubes"></i> Consulta de inventario</li>
            </ul>

            <div class="tab-content">

                <!--=====================================
                TAB: EXISTENCIAS
                ======================================-->
                <div class="tab-pane active" id="tabExistencias">

                    <div class="row" style="margin-bottom:10px">
                        <div class="col-md-3 col-sm-6">
                            <input type="text" class="form-control" id="filtroBusquedaExistencia"
                                placeholder="Buscar por nombre o código">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <select class="form-control" id="filtroCategoriaExistencia">
                                <option value="">Todas las categorías</option>
                                <?php foreach ($categorias as $cat): ?>
                                <option value="<?= (int)$cat["id"] ?>"><?= h($cat["nombre"]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <select class="form-control" id="filtroAlertaExistencia">
                                <option value="">Todos los niveles</option>
                                <option value="bajo">Stock mínimo o menor</option>
                                <option value="sin">Sin existencias</option>
                                <option value="ok">Por encima del mínimo</option>
                            </select>
                        </div>
                        <div class="col-md-4 col-sm-6">
                            <button type="button" class="btn btn-default" id="btnFiltrarExistencias">
                                <i class="fa fa-filter"></i> Filtrar
                            </button>
                            <?php if ($puedeOperar): ?>
                            <button type="button" class="btn btn-warning" id="btnNuevoAjuste">
                                <i class="fa fa-sliders"></i> Nuevo ajuste
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th style="width:90px">Código</th>
                                    <th>Producto</th>
                                    <th style="width:150px">Categoría</th>
                                    <th style="width:90px" class="text-right">Stock</th>
                                    <th style="width:90px" class="text-right">Mínimo</th>
                                    <th style="width:110px" class="text-right">Costo U.</th>
                                    <th style="width:100px" class="text-right">Valorizado</th>
                                    <th style="width:110px">Estado</th>
                                    <th style="width:140px" class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="tablaExistencias">
                                <tr><td colspan="9" class="text-center text-muted">Cargando existencias...</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="row">
                        <div class="col-md-6 text-left"><span class="text-muted" id="infoExistencias"></span></div>
                        <div class="col-md-6 text-right"><ul class="pagination" id="paginacionExistencias"></ul></div>
                    </div>
                </div>

                <!--=====================================
                TAB: KARDEX
                ======================================-->
                <div class="tab-pane" id="tabKardex">

                    <div class="row" style="margin-bottom:10px">
                        <div class="col-md-3 col-sm-6">
                            <input type="text" class="form-control" id="filtroBusquedaKardex"
                                placeholder="Buscar producto">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <select class="form-control" id="filtroTipoKardex">
                                <option value="">Todos los tipos</option>
                                <?php foreach ($tipos as $clave => $etiqueta): ?>
                                <option value="<?= h($clave) ?>"><?= h($etiqueta) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <input type="date" class="form-control" id="filtroDesdeKardex" title="Desde">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <input type="date" class="form-control" id="filtroHastaKardex" title="Hasta">
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <button type="button" class="btn btn-default" id="btnFiltrarKardex">
                                <i class="fa fa-filter"></i> Filtrar
                            </button>
                            <button type="button" class="btn btn-default" id="btnLimpiarKardex" title="Limpiar">
                                <i class="fa fa-eraser"></i>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th style="width:140px">Fecha</th>
                                    <th style="width:90px">Código</th>
                                    <th>Producto</th>
                                    <th style="width:180px">Movimiento</th>
                                    <th style="width:90px" class="text-right">Cantidad</th>
                                    <th style="width:100px" class="text-right">Anterior</th>
                                    <th style="width:100px" class="text-right">Posterior</th>
                                    <th>Detalle</th>
                                    <th style="width:130px">Usuario</th>
                                </tr>
                            </thead>
                            <tbody id="tablaKardex">
                                <tr><td colspan="9" class="text-center text-muted">Cargando movimientos...</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="row">
                        <div class="col-md-6 text-left"><span class="text-muted" id="infoKardex"></span></div>
                        <div class="col-md-6 text-right"><ul class="pagination" id="paginacionKardex"></ul></div>
                    </div>
                </div>

            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL: AJUSTE DE STOCK
=====================================-->
<div id="modalAjuste" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formAjuste">
                <?= campoCSRF() ?>
                <div class="modal-header" style="background:#f39c12; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Ajuste manual de stock</h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Producto <span class="text-red">*</span></label>
                        <input type="text" class="form-control" id="buscarProductoAjuste"
                            placeholder="Escribir nombre o código..." autocomplete="off">
                        <div class="list-group" id="resultadosAjuste" style="max-height:200px; overflow:auto; display:none"></div>
                        <input type="hidden" name="id_producto" id="ajusteProductoId" value="0">
                        <div id="ajusteProductoInfo" class="text-muted" style="margin-top:6px"></div>
                        <span class="help-block text-red" data-error="id_producto"></span>
                    </div>
                    <div class="form-group">
                        <label>Cantidad a sumar o restar <span class="text-red">*</span></label>
                        <input type="number" step="0.001" class="form-control" name="cantidad" id="ajusteCantidad"
                            placeholder="Ej: 5 para sumar, -3 para restar" required>
                        <span class="help-block text-red" data-error="cantidad"></span>
                        <span class="help-block text-muted" id="avisoAjuste" style="display:none"></span>
                    </div>
                    <div class="form-group">
                        <label>Motivo <span class="text-red">*</span></label>
                        <input type="text" class="form-control" name="motivo" id="ajusteMotivo" maxlength="255"
                            placeholder="Ej: Merma por rotura" required>
                        <span class="help-block text-red" data-error="motivo"></span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning" id="btnGuardarAjuste">Registrar ajuste</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!--=====================================
MODAL: MOVIMIENTOS DE UN PRODUCTO
=====================================-->
<div id="modalProductoMovimientos" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#3c8dbc; color:white">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Movimientos del producto</h4>
            </div>
            <div class="modal-body" id="cuerpoMovimientosProducto"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.puedeAjustarInventario = <?= json_encode($puedeOperar) ?>;
</script>
