<?php
$puedeGestionar = es_superadmin();
$metodos = ControladorMetodosPago::ctrListar(false);
$tipos = ControladorMetodosPago::ctrTipos();
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Métodos de pago
            <small>Administración de los medios de cobro</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Métodos de pago</li>
        </ol>
    </section>

    <section class="content">

        <div class="callout callout-info">
            <h4><i class="fa fa-info-circle"></i> Cómo afecta cada medio de pago</h4>
            <ul style="margin-bottom:0">
                <li><strong>Efectivo</strong>: es el único que incrementa el efectivo físico del cajón
                    (y el único que permite entregar vuelto).</li>
                <li><strong>Digital, Tarjeta y Transferencia</strong>: no suman al efectivo del cajón;
                    se registran como pagos electrónicos para los reportes.</li>
                <li>Un método que ya se usó en una venta no se elimina: se desactiva.</li>
            </ul>
        </div>

        <div class="box">
            <div class="box-header with-border">
                <?php if ($puedeGestionar): ?>
                <button type="button" class="btn btn-primary" id="btnNuevoMetodo">
                    <i class="fa fa-plus"></i> Nuevo método de pago
                </button>
                <?php endif; ?>
                <div class="box-tools pull-right">
                    <span class="label label-default"><?= count($metodos) ?> métodos</span>
                </div>
            </div>

            <div class="box-body">
                <?php if (!$puedeGestionar): ?>
                <div class="alert alert-warning">No tienes permisos para administrar los métodos de pago.</div>
                <?php else: ?>
                <table class="table table-bordered table-striped" id="tablaMetodos" width="100%">
                    <thead>
                        <tr>
                            <th style="width:70px">#</th>
                            <th>Nombre</th>
                            <th style="width:140px">Código</th>
                            <th style="width:190px">Tipo</th>
                            <th style="width:130px">Efectivo</th>
                            <th style="width:130px">Permite cambio</th>
                            <th style="width:110px">Estado</th>
                            <th style="width:110px">Uso</th>
                            <th style="width:150px">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($metodos as $i => $m): ?>
                        <tr data-id="<?= (int)$m["id"] ?>">
                            <td><?= $i + 1 ?></td>
                            <td><?= h($m["nombre"]) ?></td>
                            <td><code><?= h($m["codigo"]) ?></code></td>
                            <td><span class="label label-info"><?= h($m["tipo_nombre"]) ?></span></td>
                            <td>
                                <?php if ((int)$m["es_efectivo"] === 1): ?>
                                <span class="label label-success">Si</span>
                                <?php else: ?>
                                <span class="label label-default">No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$m["permite_cambio"] === 1): ?>
                                <span class="label label-success">Si</span>
                                <?php else: ?>
                                <span class="label label-default">No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$m["activo"] === 1): ?>
                                <span class="label label-success">Activo</span>
                                <?php else: ?>
                                <span class="label label-default">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$m["uso"] > 0): ?>
                                <span class="label label-warning"><?= (int)$m["uso"] ?> mov.</span>
                                <?php else: ?>
                                <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <button class="btn btn-primary btnEditarMetodo" data-id="<?= (int)$m["id"] ?>"
                                        title="Editar">
                                        <i class="fa fa-pencil"></i>
                                    </button>
                                    <button class="btn btn-warning btnEstadoMetodo" data-id="<?= (int)$m["id"] ?>"
                                        data-estado="<?= (int)$m["activo"] ?>"
                                        data-nombre="<?= h($m["nombre"]) ?>" title="Activar / Desactivar">
                                        <i class="fa fa-power-off"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($metodos)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted">Todavía no hay métodos de pago registrados.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL METODO DE PAGO (crear / editar)
======================================-->
<div id="modalMetodo" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formMetodo">
                <?= campoCSRF() ?>
                <input type="hidden" name="accion" id="metodoAccion" value="crear">
                <input type="hidden" name="id" id="metodoId" value="">

                <div class="modal-header" style="background:#00a65a; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="tituloMetodo">Nuevo método de pago</h4>
                </div>

                <div class="modal-body">
                    <div class="form-group">
                        <label>Nombre</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-money"></i></span>
                            <input type="text" class="form-control" name="nombre" id="metodoNombre"
                                maxlength="50" required placeholder="EJ: Yape">
                        </div>
                        <p class="text-danger" id="errorMetodoNombre"></p>
                    </div>

                    <div class="form-group">
                        <label>Código</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-barcode"></i></span>
                            <input type="text" class="form-control" name="codigo" id="metodoCodigo"
                                maxlength="20" required placeholder="EJ: YAPE">
                        </div>
                        <p class="help-block">Identificador interno, único. Se usa al emitir comprobantes.</p>
                        <p class="text-danger" id="errorMetodoCodigo"></p>
                    </div>

                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo" class="form-control" id="metodoTipo" required>
                            <?php foreach ($tipos as $clave => $titulo): ?>
                            <option value="<?= h($clave) ?>"><?= h($titulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="help-block">Solo el tipo <strong>Efectivo</strong> incrementa el
                            efectivo físico del cajón.</p>
                        <p class="text-danger" id="errorMetodoTipo"></p>
                    </div>

                    <div class="form-group">
                        <label>Permite recibir importe mayor al total (devolver cambio)</label>
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="permite_cambio" id="metodoPermiteCambio" value="1">
                                El cliente puede pagar de más y se le devuelve el cambio
                            </label>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Orden</label>
                                <input type="number" class="form-control" name="orden" id="metodoOrden"
                                    min="0" max="999" value="0">
                                <p class="help-block">Posición en las listas del POS.</p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Estado</label>
                                <select name="activo" class="form-control" id="metodoActivo">
                                    <option value="1">Activo</option>
                                    <option value="0">Inactivo</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarMetodo">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
