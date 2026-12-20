<?php
$resumen = ControladorClientes::ctrResumen();
$tipos = ControladorClientes::TIPOS;
$puedeAdministrar = tiene_acceso(["SuperAdministrador", "Administrador", "Ventas"]);
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Clientes
            <small>Padrón para boletas y facturas</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Clientes</li>
        </ol>
    </section>

    <section class="content">

        <div class="row">
            <div class="col-md-4 col-sm-6 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner"><h3><?= (int)$resumen["total"] ?></h3><p>Clientes registrados</p></div>
                    <div class="icon"><i class="fa fa-users"></i></div>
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
                    <div class="inner"><h3><?= (int)$resumen["con_ruc"] ?></h3><p>Con RUC (facturación)</p></div>
                    <div class="icon"><i class="fa fa-building-o"></i></div>
                </div>
            </div>
        </div>

        <div class="box">
            <div class="box-header with-border">
                <?php if ($puedeAdministrar): ?>
                <button type="button" class="btn btn-primary" id="btnNuevoCliente">
                    <i class="fa fa-user-plus"></i> Nuevo cliente
                </button>
                <?php endif; ?>
                <div class="box-tools">
                    <span class="text-muted" id="infoPaginaClientes">Cargando...</span>
                </div>
            </div>

            <div class="box-body">
                <div class="row" style="margin-bottom:12px">
                    <div class="col-md-4">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-search"></i></span>
                            <input type="text" class="form-control" id="filtroBusquedaCliente"
                                placeholder="Buscar por nombre, DNI/RUC, correo o telefono">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroTipoDocCliente">
                            <option value="">Todos los documentos</option>
                            <?php foreach ($tipos as $clave => $etiqueta): ?>
                            <option value="<?= h($clave) ?>"><?= h($etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-control" id="filtroEstadoCliente">
                            <option value="">Todos</option>
                            <option value="1">Activos</option>
                            <option value="0">Inactivos</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroOrdenCliente">
                            <option value="nombre">Orden: Nombre (A-Z)</option>
                            <option value="nombre_desc">Orden: Nombre (Z-A)</option>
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
                                <th>Nombre / Razón social</th>
                                <th style="width:180px">Dirección</th>
                                <th style="width:120px">Teléfono</th>
                                <th style="width:80px" class="text-right">Ventas</th>
                                <th style="width:90px">Estado</th>
                                <th style="width:130px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tablaClientes">
                            <tr><td colspan="8" class="text-center text-muted">Cargando clientes...</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-center">
                    <ul class="pagination" id="paginacionClientes"></ul>
                </div>
            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL CLIENTE (crear / editar)
=====================================-->
<div id="modalCliente" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formCliente">
                <?= campoCSRF() ?>
                <input type="hidden" name="accion" id="clienteAccion" value="crear">
                <input type="hidden" name="id" id="clienteId" value="">

                <div class="modal-header" style="background:#00a65a; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="tituloCliente">Nuevo cliente</h4>
                </div>

                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Tipo de documento</label>
                                <select class="form-control" name="tipo_documento" id="clienteTipoDoc">
                                    <?php foreach ($tipos as $clave => $etiqueta): ?>
                                    <option value="<?= h($clave) ?>"><?= h($etiqueta) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Número de documento</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" name="numero_documento"
                                        id="clienteDocumento" maxlength="15">
                                    <span class="input-group-btn">
                                        <button type="button" class="btn btn-info" id="btnConsultarCliente"
                                            title="Consultar DNI/RUC"><i class="fa fa-search"></i></button>
                                    </span>
                                </div>
                                <p class="text-danger" data-error="numero_documento"></p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Estado</label>
                                <select class="form-control" name="estado" id="clienteEstado">
                                    <option value="1">Activo</option>
                                    <option value="0">Inactivo</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Nombre o razón social *</label>
                        <input type="text" class="form-control" name="nombre" id="clienteNombre"
                            maxlength="100" required>
                        <p class="text-danger" data-error="nombre"></p>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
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
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Correo</label>
                                <input type="email" class="form-control" name="email" maxlength="100">
                                <p class="text-danger" data-error="email"></p>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Ubigeo (6 dígitos)</label>
                                <input type="text" class="form-control" name="ubigeo" maxlength="6"
                                    placeholder="Opcional">
                            </div>
                        </div>
                        <div class="col-md-9">
                            <div class="form-group">
                                <label>Observaciones</label>
                                <input type="text" class="form-control" name="observaciones" maxlength="255">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarCliente">Guardar cliente</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.tienePerfilAdminClientes = <?= json_encode(tiene_acceso(["SuperAdministrador", "Administrador", "Ventas"])) ?>;
</script>
