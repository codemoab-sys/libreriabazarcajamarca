<?php
$puedeGestionar = tiene_acceso(["SuperAdministrador", "Administrador", "Almacen"]);
$puedeAnular = tiene_acceso(["SuperAdministrador", "Administrador"]);
$meta = ControladorCompras::ctrMetadatos();
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper modulo-compras">
    <section class="content-header">
        <h1>
            Compras
            <small>Ingreso de mercadería a proveedores</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Compras</li>
        </ol>
    </section>

    <section class="content">

        <?php if (!$puedeGestionar): ?>
        <div class="callout callout-warning">
            <h4>Sin permisos</h4>
            <p>Tu perfil no tiene acceso a la gestión de compras.</p>
        </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner">
                        <h3 id="kpiComprasRegistradas"><?= (int)($meta["resumen"]["registradas"] ?? 0) ?></h3>
                        <p>Compras registradas</p>
                    </div>
                    <div class="icon"><i class="fa fa-clipboard"></i></div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-yellow">
                    <div class="inner">
                        <h3 id="kpiComprasBorradores"><?= (int)($meta["resumen"]["borradores"] ?? 0) ?></h3>
                        <p>Borradores</p>
                    </div>
                    <div class="icon"><i class="fa fa-file-text-o"></i></div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-red">
                    <div class="inner">
                        <h3 id="kpiComprasAnuladas"><?= (int)($meta["resumen"]["anuladas"] ?? 0) ?></h3>
                        <p>Anuladas</p>
                    </div>
                    <div class="icon"><i class="fa fa-ban"></i></div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-green">
                    <div class="inner">
                        <h3 id="kpiComprasMonto">S/ <?= number_format((float)($meta["resumen"]["monto_registradas"] ?? 0), 2) ?></h3>
                        <p>Monto registrado</p>
                    </div>
                    <div class="icon"><i class="fa fa-money"></i></div>
                </div>
            </div>
        </div>

        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Historial de compras</h3>
                <div class="box-tools">
                    <?php if ($puedeGestionar): ?>
                    <a href="nueva_compra" class="btn btn-primary btn-sm" id="btnNuevaCompra">
                        <i class="fa fa-plus"></i> Nueva compra
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="box-body">
                <div class="row" style="margin-bottom:12px">
                    <div class="col-xs-12 col-sm-6 col-md-3">
                        <input type="text" class="form-control" id="filtroBusquedaCompra"
                            placeholder="Buscar por numero o proveedor">
                    </div>
                    <div class="col-xs-6 col-sm-6 col-md-2">
                        <select class="form-control" id="filtroEstadoCompra">
                            <option value="">Todos los estados</option>
                            <?php foreach ($meta["estados"] as $estado): ?>
                            <option value="<?= h($estado) ?>"><?= h($estado) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-xs-6 col-sm-6 col-md-2">
                        <input type="date" class="form-control" id="filtroDesde" title="Fecha desde">
                    </div>
                    <div class="col-xs-6 col-sm-6 col-md-2">
                        <input type="date" class="form-control" id="filtroHasta" title="Fecha hasta">
                    </div>
                    <div class="col-xs-12 col-sm-6 col-md-3">
                        <button type="button" class="btn btn-default" id="btnFiltrarCompras">
                            <i class="fa fa-filter"></i> Filtrar
                        </button>
                        <button type="button" class="btn btn-default" id="btnLimpiarFiltros" title="Limpiar">
                            <i class="fa fa-eraser"></i>
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead>
                            <tr>
                                <th style="width:60px">#</th>
                                <th style="width:100px">Fecha</th>
                                <th>Proveedor</th>
                                <th style="width:170px">Comprobante</th>
                                <th style="width:70px" class="text-center">Ítems</th>
                                <th style="width:110px" class="text-right">Total</th>
                                <th style="width:110px" class="text-right">Saldo</th>
                                <th style="width:110px">Estado</th>
                                <th style="width:130px">Responsable</th>
                                <th style="width:220px" class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tablaCompras">
                            <tr><td colspan="10" class="text-center text-muted">Cargando compras...</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-center">
                    <ul class="pagination" id="paginacionCompras"></ul>
                </div>
            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL: VER COMPRA
=====================================-->
<div id="modalVerCompra" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#00c0ef; color:white">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Detalle de compra</h4>
            </div>
            <div class="modal-body" id="cuerpoVerCompra"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!--=====================================
MODAL: ANULAR COMPRA
=====================================-->
<div id="modalAnularCompra" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formAnularCompra">
                <?= campoCSRF() ?>
                <input type="hidden" name="id" id="anularCompraId" value="0">
                <div class="modal-header" style="background:#dd4b39; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Anular compra</h4>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        Se revertirá el inventario de los productos de esta compra.
                    </div>
                    <div class="form-group">
                        <label>Motivo de la anulación <span class="text-red">*</span></label>
                        <input type="text" class="form-control" name="motivo" id="motivoAnulacion"
                            maxlength="255" required placeholder="Ej: Error en los precios del proveedor">
                        <span class="help-block text-red" data-error="motivo"></span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger" id="btnConfirmarAnulacion">Anular compra</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!--=====================================
MODAL: PAGO DE COMPRA A CREDITO
=====================================-->
<div id="modalPagarCompra" class="modal fade" role="dialog">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <form id="formPagarCompra">
                <?= campoCSRF() ?>
                <input type="hidden" name="id" id="pagarCompraId" value="0">
                <div class="modal-header" style="background:#00a65a; color:white">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                    <h4 class="modal-title"><i class="fa fa-money"></i> Registrar pago</h4>
                </div>
                <div class="modal-body">
                    <p class="text-muted" style="margin-bottom:8px">
                        Compra <strong id="pagarCompraRef"></strong><br>
                        Saldo pendiente: <strong class="text-red" id="pagarCompraSaldo">S/ 0.00</strong>
                    </p>
                    <div class="form-group">
                        <label for="pagoCompraFecha">Fecha *</label>
                        <input type="date" class="form-control" name="fecha" id="pagoCompraFecha" required>
                    </div>
                    <div class="form-group">
                        <label for="pagoCompraMonto">Monto (S/) *</label>
                        <input type="number" class="form-control" name="monto" id="pagoCompraMonto"
                            min="0.01" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="pagoCompraMetodo">Método</label>
                        <select class="form-control" name="metodo" id="pagoCompraMetodo">
                            <option value="EFECTIVO">Efectivo</option>
                            <option value="TRANSFERENCIA">Transferencia</option>
                            <option value="OTRO">Otro</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="pagoCompraReferencia">Referencia</label>
                        <input type="text" class="form-control" name="referencia" id="pagoCompraReferencia"
                            maxlength="60" placeholder="N.º operación (opcional)">
                    </div>
                    <p class="text-danger" id="pagoCompraError"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnConfirmarPagoCompra">
                        <i class="fa fa-check"></i> Registrar pago
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.tienePerfilCompras = <?= json_encode($puedeGestionar) ?>;
    window.tienePerfilAnularCompras = <?= json_encode($puedeAnular) ?>;
    window.COMPRAS_IGV = <?= json_encode((float)$meta["porcentaje_igv"]) ?>;
</script>
