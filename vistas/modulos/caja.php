<?php
$estado = ControladorCaja::ctrEstado();
$abierta = !empty($estado["abierta"]);
$apertura = $estado["apertura"];
$resumen = $estado["resumen"];
$metodos = $estado["metodos"];
$movimientos = $estado["movimientos"];
$puedeOperar = tiene_acceso(["SuperAdministrador", "Administrador", "Caja"]);
$idUsuarioSesion = (int)($_SESSION["id"] ?? 0);
$vendedoresRaw = ControladorUsuarios::ctrListar(["estado" => 1, "porPagina" => 100]);
$vendedores = array_values(array_filter($vendedoresRaw["datos"] ?? [], function ($u) {
    return in_array($u["perfil"], ["SuperAdministrador", "Administrador", "Ventas", "Caja"], true);
}));
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Caja
            <small>Apertura, movimientos y arqueo</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Caja</li>
        </ol>
    </section>

    <section class="content">

        <?php if (!$puedeOperar): ?>
        <div class="callout callout-warning">
            <h4>Sin permisos</h4>
            <p>Tu perfil no tiene acceso a la gestión de caja.</p>
        </div>
        <?php endif; ?>

        <!--=====================================
        CAJA SIN APERTURA
        ======================================-->
        <div id="panelSinApertura" class="row" <?= $abierta ? 'style="display:none"' : '' ?>>
            <div class="col-md-4">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title">Abrir caja</h3>
                    </div>
                    <form id="formAbrirCaja">
                        <?= campoCSRF() ?>
                        <div class="box-body">
                            <div class="form-group">
                                <label for="vendedorCaja">Vendedor</label>
                                <select class="form-control" name="id_vendedor" id="vendedorCaja">
                                    <?php foreach ($vendedores as $v): ?>
                                    <option value="<?= (int)$v["id"] ?>" <?= (int)$v["id"] === $idUsuarioSesion ? 'selected' : '' ?>>
                                        <?= h($v["nombre"]) ?> (<?= h($v["perfil"]) ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Monto inicial en efectivo (S/)</label>
                                <div class="input-group">
                                    <span class="input-group-addon">S/</span>
                                    <input type="number" step="0.01" min="0" class="form-control"
                                        name="monto_inicial" id="montoInicialCaja" value="0.00" required>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="referenciaCaja">Número de referencia</label>
                                <input type="text" class="form-control" name="numero_referencia"
                                    id="referenciaCaja" maxlength="10" placeholder="Opcional">
                                <span class="help-block">Hasta 10 caracteres. Ej. TURNO-01.</span>
                            </div>
                            <p class="text-muted">Registra el dinero con el que inicias el turno.</p>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary btn-block" id="btnAbrirCaja"
                                <?= $puedeOperar ? '' : 'disabled' ?>>
                                <i class="fa fa-unlock-alt"></i> Abrir caja
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-md-8">
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title">¿Cómo funciona?</h3>
                    </div>
                    <div class="box-body">
                        <ul class="list-unstyled">
                            <li><i class="fa fa-circle-o text-aqua"></i> <strong>Abrir:</strong> indica el dinero inicial en caja.</li>
                            <li><i class="fa fa-circle-o text-green"></i> <strong>Operar:</strong> cada venta y cada ingreso/egreso se registra en el turno.</li>
                            <li><i class="fa fa-circle-o text-yellow"></i> <strong>Arquear:</strong> al cerrar ingresas el efectivo contado y el sistema calcula la diferencia.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!--=====================================
        CAJA ABIERTA
        ======================================-->
        <div id="panelConApertura" <?= $abierta ? '' : 'style="display:none"' ?>>

            <div class="row">
                <div class="col-md-3 col-sm-6 col-xs-6">
                    <div class="small-box bg-aqua">
                        <div class="inner">
                            <h3 id="kpiEfectivoEsperado">S/ <?= number_format((float)($resumen["efectivo_esperado"] ?? 0), 2) ?></h3>
                            <p>Efectivo esperado</p>
                        </div>
                        <div class="icon"><i class="fa fa-money"></i></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 col-xs-6">
                    <div class="small-box bg-green">
                        <div class="inner">
                            <h3 id="kpiVentas">S/ <?= number_format((float)($resumen["ventas"] ?? 0), 2) ?></h3>
                            <p>Ventas del turno</p>
                        </div>
                        <div class="icon"><i class="fa fa-shopping-cart"></i></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 col-xs-6">
                    <div class="small-box bg-yellow">
                        <div class="inner">
                            <h3 id="kpiIngresos">S/ <?= number_format((float)($resumen["ingresos"] ?? 0), 2) ?></h3>
                            <p>Ingresos manuales</p>
                        </div>
                        <div class="icon"><i class="fa fa-arrow-up"></i></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 col-xs-6">
                    <div class="small-box bg-red">
                        <div class="inner">
                            <h3 id="kpiEgresos">S/ <?= number_format((float)($resumen["egresos"] ?? 0), 2) ?></h3>
                            <p>Egresos</p>
                        </div>
                        <div class="icon"><i class="fa fa-arrow-down"></i></div>
                    </div>
                </div>
            </div>

            <div class="box box-primary">
                <div class="box-header with-border">
                    <h3 class="box-title">Turno en curso</h3>
                    <div class="box-tools pull-right">
                        <span class="label label-info" id="infoApertura">
                            Apertura #<?= (int)($apertura["id"] ?? 0) ?> ·
                            <?= h(date('d/m/Y H:i', strtotime($apertura["fecha_apertura"] ?? 'now'))) ?> ·
                            <?= h($apertura["responsable"] ?? '') ?>
                            <?php if (!empty($apertura["numero_referencia"])): ?>
                            · Ref. <?= h($apertura["numero_referencia"]) ?>
                            <?php endif; ?>
                        </span>
                        <?php if ($puedeOperar): ?>
                        <button type="button" class="btn btn-danger btn-sm" id="btnCerrarCaja" style="margin-left:8px">
                            <i class="fa fa-lock"></i> Cerrar caja
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="box-body">
                    <div class="row">
                        <!--=====================================
                        RESUMEN DEL TURNO
                        ======================================-->
                        <div class="col-md-4">
                            <div class="callout callout-info">
                                <h4><i class="fa fa-calculator"></i> Resumen del turno</h4>
                                <dl class="dl-horizontal" style="margin-bottom:0">
                                    <dt>Vendedor</dt>
                                    <dd><?= h($apertura["responsable"] ?? '—') ?></dd>
                                    <dt>Referencia</dt>
                                    <dd><?= h($apertura["numero_referencia"] ?? '') ?: '—' ?></dd>
                                    <dt>Monto inicial</dt>
                                    <dd id="textoMontoInicial">S/ <?= number_format((float)($apertura["monto_inicial"] ?? 0), 2) ?></dd>
                                    <dt>Efectivo esperado</dt>
                                    <dd id="textoEfectivoEsperado" class="text-bold">
                                        S/ <?= number_format((float)($resumen["efectivo_esperado"] ?? 0), 2) ?>
                                    </dd>
                                    <dt>Operaciones</dt>
                                    <dd id="textoOperaciones"><?= (int)($resumen["operaciones"] ?? 0) ?></dd>
                                </dl>
                            </div>
                            <p class="text-muted" style="font-size:12px">
                                El efectivo esperado solo suma lo que queda en el cajón
                                (efectivo y movimientos sin método). Yape, Plin y tarjetas
                                no cuentan como efectivo físico.
                            </p>
                        </div>

                        <!--=====================================
                        REGISTRAR MOVIMIENTO
                        ======================================-->
                        <div class="col-md-8">
                            <div class="callout callout-warning">
                                <h4><i class="fa fa-plus-circle"></i> Registrar movimiento</h4>
                                <p class="text-muted" style="margin:0 0 10px">
                                    Ingreso o egreso manual del turno. Elige el método
                                    (efectivo, Yape, Plin, tarjeta, ...) para que quede
                                    en el control por método de pago.
                                </p>
                                <?php if ($puedeOperar): ?>
                                <form id="formMovimientoCaja">
                                    <?= campoCSRF() ?>
                                    <div class="row">
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="tipoMovimiento">Tipo</label>
                                                <select class="form-control" name="tipo" id="tipoMovimiento">
                                                    <option value="INGRESO">Ingreso</option>
                                                    <option value="EGRESO">Egreso</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="montoMovimiento">Monto (S/)</label>
                                                <input type="number" step="0.01" min="0.01" class="form-control"
                                                    name="monto" id="montoMovimiento" required>
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="metodoMovimiento">Método</label>
                                                <select class="form-control" name="id_metodo_pago" id="metodoMovimiento">
                                                    <option value="">Efectivo (sin método)</option>
                                                    <?php foreach ($metodos as $m): ?>
                                                    <option value="<?= (int)$m["id"] ?>"
                                                        data-efectivo="<?= (int)$m["es_efectivo"] ?>">
                                                        <?= h($m["nombre"]) ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="btnMovimiento">&nbsp;</label>
                                                <button type="submit" class="btn btn-success btn-block" id="btnMovimiento">
                                                    <i class="fa fa-check"></i> Registrar
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group" style="margin-bottom:0">
                                        <label for="descripcionMovimiento">Descripción / motivo</label>
                                        <input type="text" class="form-control" name="descripcion"
                                            id="descripcionMovimiento" maxlength="255"
                                            placeholder="EJ: PAGO DE TRANSPORTE" required>
                                    </div>
                                </form>
                                <?php else: ?>
                                <p class="text-muted" style="margin:0">
                                    Tu perfil tiene acceso de solo lectura a la caja.
                                </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="box box-info">
                <div class="box-header with-border">
                    <h3 class="box-title">Control por método de pago</h3>
                    <div class="box-tools pull-right">
                        <span class="text-muted">Ventas, ingresos y egresos del turno</span>
                    </div>
                </div>
                <div class="box-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th>Método</th>
                                    <th class="text-right">Ventas</th>
                                    <th class="text-right">Ingresos</th>
                                    <th class="text-right">Egresos</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody id="tablaMetodosCaja">
                                <?php if (!empty($resumen["por_metodo"])): ?>
                                <?php foreach ($resumen["por_metodo"] as $pm): ?>
                                <tr>
                                    <td>
                                        <span class="label <?= (int)$pm["es_efectivo"] === 1 ? 'label-success' : 'label-info' ?>">
                                            <?= h($pm["metodo"]) ?>
                                        </span>
                                    </td>
                                    <td class="text-right">S/ <?= number_format((float)$pm["ventas"], 2) ?></td>
                                    <td class="text-right">S/ <?= number_format((float)$pm["ingresos"], 2) ?></td>
                                    <td class="text-right">S/ <?= number_format((float)$pm["egresos"], 2) ?></td>
                                    <td class="text-right text-bold">S/ <?= number_format((float)$pm["total"], 2) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted">
                                        Sin movimientos en este turno.
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="box">
                <div class="box-header with-border">
                    <h3 class="box-title">Movimientos del turno</h3>
                    <div class="box-tools">
                        <span class="text-muted" id="infoMovimientos"></span>
                    </div>
                </div>
                <div class="box-body">
                    <div class="row" style="margin-bottom:10px">
                        <div class="col-md-3">
                            <label for="filtroTipoMovimiento" class="text-muted" style="font-size:12px">Tipo</label>
                            <select class="form-control" id="filtroTipoMovimiento">
                                <option value="">Todos los tipos</option>
                                <option value="VENTA">Ventas</option>
                                <option value="INGRESO">Ingresos</option>
                                <option value="EGRESO">Egresos</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="filtroMetodoMovimiento" class="text-muted" style="font-size:12px">Método de pago</label>
                            <select class="form-control" id="filtroMetodoMovimiento">
                                <option value="0">Todos los métodos</option>
                                <option value="-1">Efectivo (sin método)</option>
                                <?php foreach ($metodos as $m): ?>
                                <option value="<?= (int)$m["id"] ?>"><?= h($m["nombre"]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th style="width:130px">Fecha</th>
                                    <th style="width:110px">Tipo</th>
                                    <th>Descripción</th>
                                    <th style="width:150px">Método</th>
                                    <th style="width:90px">Efectivo</th>
                                    <th style="width:110px" class="text-right">Monto</th>
                                    <th style="width:140px">Usuario</th>
                                </tr>
                            </thead>
                            <tbody id="tablaMovimientosCaja">
                                <tr><td colspan="7" class="text-center text-muted">Cargando movimientos...</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center">
                        <ul class="pagination" id="paginacionMovimientos"></ul>
                    </div>
                </div>
            </div>

        </div>

        <!--=====================================
        HISTORIAL DE CIERRES
        ======================================-->
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">Historial de cierres</h3>
                <div class="box-tools pull-right">
                    <span class="text-muted">Aperturas y cierres registrados</span>
                </div>
            </div>
            <div class="box-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Apertura</th>
                                <th>Cierre</th>
                                    <th>Responsable</th>
                                    <th>Referencia</th>
                                    <th class="text-right">Inicial</th>
                                <th class="text-right">Esperado</th>
                                <th class="text-right">Contado</th>
                                <th class="text-right">Diferencia</th>
                                <th style="width:110px" class="text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tablaHistorialCaja">
                            <tr><td colspan="10" class="text-center text-muted">Cargando...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL CIERRE DE CAJA
=====================================-->
<div id="modalCerrarCaja" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formCerrarCaja">
                <?= campoCSRF() ?>
                <div class="modal-header" style="background:#dd4b39; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Arqueo y cierre de caja</h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Efectivo esperado en caja</label>
                        <p class="form-control-static text-bold" id="esperadoCierreModal">S/ 0.00</p>
                    </div>
                    <div class="form-group">
                        <label>Efectivo contado (S/)</label>
                        <input type="number" step="0.01" min="0" class="form-control" name="monto_contado"
                            id="contadoCierre" required autofocus>
                    </div>
                    <div class="form-group">
                        <label>Observaciones</label>
                        <input type="text" class="form-control" name="observaciones" maxlength="255"
                            placeholder="Opcional">
                    </div>
                    <div class="alert alert-info" id="avisoDiferencia" style="display:none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger" id="btnConfirmarCierre">Cerrar caja</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!--=====================================
MODAL DETALLE DE CAJA
====================================-->
<div id="modalDetalleCaja" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#00c0ef;color:#fff">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="tituloDetalleCaja">Detalle de caja</h4>
            </div>
            <div class="modal-body">
                <div id="detalleCajaCargando" class="text-center" style="display:none;padding:20px">
                    <i class="fa fa-spinner fa-spin fa-2x"></i>
                    <p class="text-muted" style="margin-top:8px">Cargando detalle...</p>
                </div>
                <div id="detalleCajaError" class="alert alert-danger" style="display:none"></div>

                <div id="detalleCajaContenido" style="display:none">
                    <div class="row">
                        <div class="col-sm-6">
                            <h4>Apertura</h4>
                            <table class="table table-bordered" style="margin-bottom:10px">
                                <tr><td style="width:45%">Fecha</td><td id="detFechaApertura">—</td></tr>
                                <tr><td>Responsable</td><td id="detResponsableApertura">—</td></tr>
                                <tr><td>Monto inicial</td><td id="detMontoInicial">—</td></tr>
                                <tr><td>Referencia</td><td id="detReferencia">—</td></tr>
                                <tr><td>Estado</td><td id="detEstado">—</td></tr>
                            </table>
                        </div>
                        <div class="col-sm-6">
                            <h4>Cierre</h4>
                            <table class="table table-bordered" style="margin-bottom:10px">
                                <tr><td style="width:45%">Fecha</td><td id="detFechaCierre">—</td></tr>
                                <tr><td>Responsable</td><td id="detResponsableCierre">—</td></tr>
                                <tr><td>Efectivo esperado</td><td id="detEsperado">—</td></tr>
                                <tr><td>Efectivo contado</td><td id="detContado">—</td></tr>
                                <tr><td>Diferencia</td><td id="detDiferencia">—</td></tr>
                                <tr><td>Observaciones</td><td id="detObservaciones">—</td></tr>
                            </table>
                        </div>
                    </div>

                    <div class="row" style="margin-bottom:10px">
                        <div class="col-sm-4 col-xs-6">
                            <div class="small-box bg-green" style="margin-bottom:10px">
                                <div class="inner"><h3 id="detVentas">S/ 0.00</h3><p>Ventas</p></div>
                            </div>
                        </div>
                        <div class="col-sm-4 col-xs-6">
                            <div class="small-box bg-yellow" style="margin-bottom:10px">
                                <div class="inner"><h3 id="detIngresos">S/ 0.00</h3><p>Ingresos</p></div>
                            </div>
                        </div>
                        <div class="col-sm-4 col-xs-6">
                            <div class="small-box bg-red" style="margin-bottom:10px">
                                <div class="inner"><h3 id="detEgresos">S/ 0.00</h3><p>Egresos</p></div>
                            </div>
                        </div>
                    </div>

                    <h4>Control por método de pago</h4>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th>Método</th>
                                    <th class="text-right">Ventas</th>
                                    <th class="text-right">Ingresos</th>
                                    <th class="text-right">Egresos</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody id="tablaMetodosDetalle"></tbody>
                        </table>
                    </div>

                    <h4>Movimientos <small id="detInfoMovimientos" class="text-muted"></small></h4>
                    <div class="table-responsive" style="max-height:300px;overflow-y:auto">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th style="width:130px">Fecha</th>
                                    <th style="width:110px">Tipo</th>
                                    <th>Descripción</th>
                                    <th style="width:140px">Método</th>
                                    <th style="width:110px" class="text-right">Monto</th>
                                </tr>
                            </thead>
                            <tbody id="tablaMovimientosDetalle"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.tienePerfilCaja = <?= json_encode($puedeOperar) ?>;
</script>
