<?php
$puedeConsultar = es_superadmin();
$listado = $puedeConsultar ? ControladorAuditoria::ctrListar(["porPagina" => 25]) : ["datos" => [], "total" => 0];
$acciones = $puedeConsultar ? ModeloAuditoria::mdlAcciones() : [];
$usuarios = $puedeConsultar ? ModeloAuditoria::mdlUsuarios() : [];
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Auditoría
            <small>Registro de operaciones del sistema</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Auditoría</li>
        </ol>
    </section>

    <section class="content">

        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-shield"></i> Rastro de operaciones</h3>
                <div class="box-tools pull-right">
                    <span class="label label-default" id="totalAuditoria"><?= (int)$listado["total"] ?> registros</span>
                </div>
            </div>

            <div class="box-body">
                <?php if (!$puedeConsultar): ?>
                <div class="alert alert-warning">No tienes permisos para consultar la auditoría.</div>
                <?php else: ?>

                <div class="row">
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-search"></i></span>
                            <input type="text" class="form-control" id="buscarAuditoria"
                                placeholder="Buscar en detalle, tabla o usuario">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroAccionAuditoria">
                            <option value="">Todas las acciones</option>
                            <?php foreach ($acciones as $a): ?>
                            <option value="<?= h($a) ?>"><?= h($a) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroUsuarioAuditoria">
                            <option value="">Todos los usuarios</option>
                            <?php foreach ($usuarios as $u): ?>
                            <option value="<?= (int)$u["id"] ?>"><?= h($u["nombre"]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row" style="margin-top:8px">
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-calendar"></i></span>
                            <input type="date" class="form-control" id="auditoriaDesde">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-calendar"></i></span>
                            <input type="date" class="form-control" id="auditoriaHasta">
                        </div>
                    </div>
                </div>

                <div class="table-responsive" style="margin-top:12px">
                    <table class="table table-bordered table-striped" id="tablaAuditoria">
                        <thead>
                            <tr>
                                <th style="width:70px">#</th>
                                <th style="width:150px">Fecha</th>
                                <th style="width:180px">Acción</th>
                                <th style="width:170px">Usuario</th>
                                <th style="width:130px">Tabla</th>
                                <th>Detalle</th>
                                <th style="width:120px">IP</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyAuditoria">
                            <?php foreach ($listado["datos"] as $i => $r): ?>
                            <tr>
                                <td><?= (int)$r["id"] ?></td>
                                <td><small><?= h($r["fecha"]) ?></small></td>
                                <td><span class="label label-info"><?= h($r["accion"]) ?></span></td>
                                <td><?= h($r["usuario"] ?: "sistema") ?></td>
                                <td><small><?= h($r["tabla"] ?: "-") ?></small></td>
                                <td><small><?= h($r["detalle"]) ?></small></td>
                                <td><small><?= h($r["ip"]) ?></small></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($listado["datos"])): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted">No hay registros de auditoría.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="row" id="paginacionAuditoria"></div>
                <?php endif; ?>
            </div>
        </div>

    </section>
</div>
