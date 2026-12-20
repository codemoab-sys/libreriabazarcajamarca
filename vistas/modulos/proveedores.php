<?php
$resumen = ControladorProveedores::ctrResumen();
$tipos = ControladorProveedores::TIPOS;
$puedeGestionar = tiene_acceso(["SuperAdministrador", "Administrador", "Almacen"]);
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Proveedores
            <small>Maestro de abastecimiento</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Proveedores</li>
        </ol>
    </section>

    <section class="content">

        <div class="row">
            <div class="col-md-4 col-sm-6 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner"><h3><?= (int)$resumen["total"] ?></h3><p>Proveedores registrados</p></div>
                    <div class="icon"><i class="fa fa-truck"></i></div>
                </div>
            </div>
            <div class="col-md-4 col-sm-6 col-xs-6">
                <div class="small-box bg-green">
                    <div class="inner"><h3><?= (int)$resumen["activos"] ?></h3><p>Activos</p></div>
                    <div class="icon"><i class="fa fa-check-circle"></i></div>
                </div>
            </div>
            <div class="col-md-4 col-sm-6 col-xs-6">
                <div class="small-box bg-yellow">
                    <div class="inner"><h3><?= (int)$resumen["con_ruc"] ?></h3><p>Con RUC</p></div>
                    <div class="icon"><i class="fa fa-building-o"></i></div>
                </div>
            </div>
        </div>

        <div class="box">
            <div class="box-header with-border">
                <?php if ($puedeGestionar): ?>
                <button type="button" class="btn btn-primary" id="btnNuevoProveedor">
                    <i class="fa fa-plus"></i> Nuevo proveedor
                </button>
                <?php endif; ?>
                <div class="box-tools">
                    <span class="text-muted" id="infoPaginaProveedores">Cargando...</span>
                </div>
            </div>

            <div class="box-body">
                <div class="row" style="margin-bottom:12px">
                    <div class="col-md-4">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-search"></i></span>
                            <input type="text" class="form-control" id="filtroBusquedaProveedor"
                                placeholder="Buscar por razón social, RUC/DNI o contacto">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroTipoDocProveedor">
                            <option value="">Todos los documentos</option>
                            <?php foreach ($tipos as $clave => $etiqueta): ?>
                            <option value="<?= h($clave) ?>"><?= h($etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-control" id="filtroEstadoProveedor">
                            <option value="">Todos</option>
                            <option value="1">Activos</option>
                            <option value="0">Inactivos</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroOrdenProveedor">
                            <option value="razon_social">Orden: Razón social (A-Z)</option>
                            <option value="razon_social_desc">Orden: Razón social (Z-A)</option>
                            <option value="documento">Orden: Documento</option>
                            <option value="reciente">Orden: Más recientes</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead>
                            <tr>
                                <th style="width:60px">#</th>
                                <th style="width:140px">Documento</th>
                                <th>Razón social</th>
                                <th style="width:170px">Dirección</th>
                                <th style="width:140px">Contacto</th>
                                <th style="width:80px" class="text-right">Compras</th>
                                <th style="width:90px">Estado</th>
                                <th style="width:130px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tablaProveedores">
                            <tr><td colspan="8" class="text-center text-muted">Cargando proveedores...</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-center">
                    <ul class="pagination" id="paginacionProveedores"></ul>
                </div>
            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL PROVEEDOR (crear / editar)
=====================================-->
<div id="modalProveedor" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formProveedor">
                <?= campoCSRF() ?>
                <input type="hidden" name="accion" id="proveedorAccion" value="crear">
                <input type="hidden" name="id" id="proveedorId" value="">

                <div class="modal-header" style="background:#00a65a; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="tituloProveedor">Nuevo proveedor</h4>
                </div>

                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Tipo de documento</label>
                                <select class="form-control" name="tipo_documento" id="proveedorTipoDoc">
                                    <?php foreach ($tipos as $clave => $etiqueta): ?>
                                    <option value="<?= h($clave) ?>"><?= h($etiqueta) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Número de documento</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" name="numero_documento"
                                        id="proveedorDocumento" maxlength="15">
                                    <span class="input-group-btn">
                                        <button type="button" class="btn btn-info" id="btnConsultarProveedor"
                                            title="Consultar DNI/RUC"><i class="fa fa-search"></i></button>
                                    </span>
                                </div>
                                <p class="text-danger" data-error="numero_documento"></p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Estado</label>
                                <select class="form-control" name="estado" id="proveedorEstado">
                                    <option value="1">Activo</option>
                                    <option value="0">Inactivo</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Nombre comercial</label>
                                <input type="text" class="form-control" name="nombre_comercial" maxlength="120">
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Razón social *</label>
                        <input type="text" class="form-control" name="razon_social" id="proveedorRazonSocial"
                            maxlength="120" required>
                        <p class="text-danger" data-error="razon_social"></p>
                    </div>

                    <div class="row">
                        <div class="col-md-5">
                            <div class="form-group">
                                <label>Dirección</label>
                                <input type="text" class="form-control" name="direccion" maxlength="150">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Teléfono</label>
                                <input type="text" class="form-control" name="telefono" maxlength="20">
                                <p class="text-danger" data-error="telefono"></p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Correo</label>
                                <input type="email" class="form-control" name="email" maxlength="100">
                                <p class="text-danger" data-error="email"></p>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-5">
                            <div class="form-group">
                                <label>Contacto</label>
                                <input type="text" class="form-control" name="contacto" maxlength="80"
                                    placeholder="Nombre del representante">
                            </div>
                        </div>
                        <div class="col-md-7">
                            <div class="form-group">
                                <label>Observaciones</label>
                                <input type="text" class="form-control" name="observaciones" maxlength="255">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarProveedor">Guardar proveedor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.tienePerfilAdminProveedores = <?= json_encode($puedeGestionar) ?>;
    window.puedeCambiarEstadoProveedores = <?= json_encode(tiene_acceso(["SuperAdministrador", "Administrador"])) ?>;
</script>
