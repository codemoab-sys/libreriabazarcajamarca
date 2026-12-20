<?php
$pendientes = ControladorComprobantes::ctrVentasSinComprobante([]);
$emitidos = ControladorComprobantes::ctrListar([]);
$csrf = tokenCSRF();
$entorno = strtoupper(ModeloConfiguracion::mdlObtener("nubefact_entorno", "demo"));
$limiteEmision = strtotime("-3 days");
?>

<div class="content-wrapper">
    <section class="content-header">
        <h1>Comprobantes electrónicos <small>Facturas y boletas vía NubeFact</small></h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Comprobantes</li>
        </ol>
    </section>

    <section class="content">

        <?php if ($entorno === "DEMO"): ?>
        <div class="callout callout-warning">
            <h4><i class="fa fa-exclamation-triangle"></i> Entorno de prueba (DEMO)</h4>
            <p>Los comprobantes emitidos ahora son documentos de prueba y <strong>no tienen validez
            ante SUNAT</strong>. Configura la cuenta de produccion en
            <a href="configuracion">Configuracion</a> antes de emitir comprobantes reales.</p>
        </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-12">
                <div class="nav-tabs-custom">
                    <ul class="nav nav-tabs">
                        <li class="active"><a href="#tabPendientes" data-toggle="tab">Por emitir / verificar <span class="badge" id="badgePendientes"><?= count($pendientes) ?></span></a></li>
                        <li><a href="#tabEmitidos" data-toggle="tab">Emitidos <span class="badge" id="badgeEmitidos"><?= count($emitidos) ?></span></a></li>
                    </ul>
                    <div class="tab-content">
                        <div class="tab-pane active" id="tabPendientes">
                            <div class="box box-primary" style="border-top:none">
                                <div class="box-body table-responsive">
                                    <table class="table table-bordered table-striped" id="tablaPendientes">
                                        <thead>
                                            <tr>
                                                <th>Venta</th>
                                                <th>Tipo</th>
                                                <th>Fecha</th>
                                                <th>Cliente</th>
                                                <th>Doc. cliente</th>
                                                <th class="text-right">Total</th>
                                                <th>Estado</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pendientes as $v): ?>
                                            <?php
                                            $estadoComp = $v["estado_comprobante"] ?? "";
                                            $esRecuperable = in_array($estadoComp, ["ENVIANDO", "ERROR", "SIN_RESPUESTA", "PENDIENTE"], true);
                                            $fechaVenta = strtotime($v["fecha"]);
                                            $fueraDePlazo = $fechaVenta && $fechaVenta < $limiteEmision;
                                            ?>
                                            <tr data-id-venta="<?= (int)$v["id"] ?>">
                                                <td><?= h($v["codigo"]) ?></td>
                                                <td><?= $v["tipo_comprobante"] === "FACTURA" ? "Factura" : "Boleta" ?></td>
                                                <td>
                                                    <?= h($v["fecha"]) ?>
                                                    <?php if ($fueraDePlazo): ?>
                                                    <br><span class="label label-warning" title="SUNAT admite emitir bienes hasta 3 dias despues de la venta">Fuera de plazo</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= h($v["cliente_nombre"]) ?></td>
                                                <td><?= h($v["tipo_documento"]) ?> <?= h($v["numero_documento"]) ?></td>
                                                <td class="text-right">S/ <?= number_format((float)$v["total"], 2) ?></td>
                                                <td>
                                                    <?php if (!$estadoComp): ?>
                                                        <span class="label label-info">Sin emitir</span>
                                                    <?php elseif ($estadoComp === "ENVIANDO"): ?>
                                                        <span class="label label-warning">Enviado, sin confirmar</span>
                                                    <?php elseif ($estadoComp === "PENDIENTE"): ?>
                                                        <span class="label label-warning">Pendiente en SUNAT</span>
                                                    <?php elseif ($estadoComp === "SIN_RESPUESTA"): ?>
                                                        <span class="label label-warning">Sin respuesta</span>
                                                    <?php elseif ($estadoComp === "ERROR"): ?>
                                                        <span class="label label-danger">Error de envio</span>
                                                    <?php endif; ?>
                                                    <?php if ($esRecuperable && $v["serie"]): ?>
                                                        <br><small class="text-muted">
                                                            <?= h($v["serie"]) ?>-<?= (int)$v["numero_comprobante"] ?>
                                                            (intento <?= (int)$v["intentos"] ?>)
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-success btnEmitir" data-id-venta="<?= (int)$v["id"] ?>" data-tipo="AUTO">
                                                        <i class="fa fa-send"></i>
                                                        <?= $estadoComp === "PENDIENTE"
                                                            ? "Verificar estado"
                                                            : ($esRecuperable ? "Verificar y reemitir" : "Emitir") ?>
                                                    </button>
                                                    <?php if ($esRecuperable && $v["id_comprobante"]): ?>
                                                    <button type="button" class="btn btn-sm btn-info btnConsultar" data-id="<?= (int)$v["id_comprobante"] ?>">
                                                        <i class="fa fa-search"></i> Consultar estado
                                                    </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    <?php if (!count($pendientes)): ?>
                                    <p class="text-muted">No hay ventas confirmadas pendientes de comprobante.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane" id="tabEmitidos">
                            <div class="box box-default" style="border-top:none">
                                <div class="box-body table-responsive">
                                    <table class="table table-bordered table-striped" id="tablaEmitidos">
                                        <thead>
                                            <tr>
                                                <th>Comprobante</th>
                                                <th>Tipo</th>
                                                <th>Venta</th>
                                                <th>Cliente</th>
                                                <th>Fecha</th>
                                                <th class="text-right">Total</th>
                                                <th>Estado</th>
                                                <th>SUNAT</th>
                                                <th>Baja</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($emitidos as $c): ?>
                                            <tr data-id="<?= (int)$c["id"] ?>">
                                                <td><?= h($c["serie"]) ?>-<?= (int)$c["numero"] ?></td>
                                                <td><?= (int)$c["tipo_de_comprobante"] === 1 ? "Factura" : "Boleta" ?></td>
                                                <td><?= h($c["venta_codigo"]) ?></td>
                                                <td><?= h($c["cliente_denominacion"]) ?></td>
                                                <td><?= h($c["fecha_emision"]) ?></td>
                                                <td class="text-right">S/ <?= number_format((float)$c["total"], 2) ?></td>
                                                <td>
                                                    <?php if ($c["estado"] === "EMITIDA"): ?>
                                                        <span class="label label-success">Emitida</span>
                                                    <?php elseif ($c["estado"] === "ANULADA"): ?>
                                                        <span class="label label-default">Anulada</span>
                                                    <?php elseif ($c["estado"] === "PENDIENTE"): ?>
                                                        <span class="label label-warning">Pendiente en SUNAT</span>
                                                    <?php elseif ($c["estado"] === "RECHAZADA"): ?>
                                                        <span class="label label-danger">Rechazada</span>
                                                    <?php elseif ($c["estado"] === "ERROR" || $c["estado"] === "SIN_RESPUESTA"): ?>
                                                        <span class="label label-warning"><?= h($c["estado"]) ?></span>
                                                    <?php else: ?>
                                                        <span class="label label-info"><?= h($c["estado"]) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($c["estado"] === "PENDIENTE"): ?>
                                                        <span class="label label-warning">Pendiente</span>
                                                    <?php elseif ($c["aceptada_por_sunat"] === null): ?>
                                                        <span class="text-muted">-</span>
                                                    <?php elseif ((int)$c["aceptada_por_sunat"] === 1): ?>
                                                        <span class="label label-success">Aceptado</span>
                                                    <?php else: ?>
                                                        <span class="label label-danger">Rechazado</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (empty($c["anulacion_estado"])): ?>
                                                        <span class="text-muted">-</span>
                                                    <?php elseif ($c["anulacion_estado"] === "ACEPTADA"): ?>
                                                        <span class="label label-default">Aceptada</span>
                                                    <?php else: ?>
                                                        <span class="label label-warning"><?= h($c["anulacion_estado"]) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-xs btn-default btnVerComprobante" data-id="<?= (int)$c["id"] ?>">
                                                        <i class="fa fa-eye"></i>
                                                    </button>
                                                    <?php if (!empty($c["enlace_del_pdf"])): ?>
                                                    <a href="<?= h($c["enlace_del_pdf"]) ?>" target="_blank" class="btn btn-xs btn-info"><i class="fa fa-file-pdf-o"></i></a>
                                                    <?php endif; ?>
                                                    <?php if ($c["estado"] !== "EMITIDA" || (int)$c["anulado"] !== 1): ?>
                                                    <button type="button" class="btn btn-xs btn-warning btnConsultar" data-id="<?= (int)$c["id"] ?>" title="Consultar estado en NubeFact">
                                                        <i class="fa fa-search"></i>
                                                        <?php if (in_array($c["estado"], ["RECHAZADA", "PENDIENTE"], true)): ?>Consultar en NubeFact<?php endif; ?>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if ($c["estado"] === "EMITIDA" && !(int)$c["anulado"]): ?>
                                                    <button type="button" class="btn btn-xs btn-danger btnAnular" data-id="<?= (int)$c["id"] ?>" title="Comunicar baja a SUNAT">
                                                        <i class="fa fa-ban"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (!empty($c["anulacion_estado"]) && $c["anulacion_estado"] !== "ACEPTADA"): ?>
                                                    <button type="button" class="btn btn-xs btn-warning btnConsultarBaja" data-id="<?= (int)$c["id"] ?>" title="Consultar comunicacion de baja">
                                                        <i class="fa fa-envelope-o"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    <?php if (!count($emitidos)): ?>
                                    <p class="text-muted">Aun no se han emitido comprobantes.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Modal de detalle del comprobante -->
<div class="modal fade" id="modalComprobante" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                <h4 class="modal-title" id="tituloComprobante">Detalle del comprobante</h4>
            </div>
            <div class="modal-body" id="cuerpoComprobante">
                <p class="text-muted">Cargando...</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
window.CSRF_TOKEN = <?= json_encode($csrf) ?>;
</script>
