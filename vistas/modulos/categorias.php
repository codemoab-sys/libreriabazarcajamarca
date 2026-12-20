<?php
$categorias = ControladorCategorias::ctrListar(false, "");
$puedeAdministrar = tiene_acceso(["SuperAdministrador", "Administrador"]);
$puedeEliminar = es_superadmin();
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Categorías
            <small>Administración del catálogo</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Categorías</li>
        </ol>
    </section>

    <section class="content">

        <div class="box">
            <div class="box-header with-border">
                <?php if ($puedeAdministrar): ?>
                <button type="button" class="btn btn-primary" id="btnNuevaCategoria">
                    <i class="fa fa-plus"></i> Nueva categoría
                </button>
                <?php endif; ?>
                <div class="box-tools pull-right">
                    <span class="label label-default"><?= count($categorias) ?> categorías</span>
                </div>
            </div>

            <div class="box-body">
                <?php if (!$puedeAdministrar): ?>
                <div class="alert alert-warning">No tienes permisos para administrar categorías.</div>
                <?php else: ?>
                <table class="table table-bordered table-striped" width="100%">
                    <thead>
                        <tr>
                            <th style="width:70px">#</th>
                            <th>Nombre</th>
                            <th style="width:140px">Productos</th>
                            <th style="width:120px">Estado</th>
                            <th style="width:160px">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categorias as $i => $c): ?>
                        <tr data-id="<?= (int)$c["id"] ?>">
                            <td><?= $i + 1 ?></td>
                            <td><?= h($c["nombre"]) ?></td>
                            <td><span class="label label-info"><?= (int)$c["total_productos"] ?></span></td>
                            <td>
                                <?php if ((int)$c["estado"] === 1): ?>
                                <span class="label label-success">Activa</span>
                                <?php else: ?>
                                <span class="label label-default">Inactiva</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <button class="btn btn-primary btnEditarCategoria" data-id="<?= (int)$c["id"] ?>"
                                        data-nombre="<?= h($c["nombre"]) ?>" data-estado="<?= (int)$c["estado"] ?>"
                                        title="Editar">
                                        <i class="fa fa-pencil"></i>
                                    </button>
                                    <?php if ($puedeEliminar): ?>
                                    <button class="btn btn-danger btnEliminarCategoria" data-id="<?= (int)$c["id"] ?>"
                                        data-nombre="<?= h($c["nombre"]) ?>" title="Eliminar">
                                        <i class="fa fa-times"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($categorias)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted">Todavía no hay categorías registradas.</td>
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
MODAL CATEGORIA (crear / editar)
=====================================-->
<div id="modalCategoria" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formCategoria" enctype="multipart/form-data">
                <?= campoCSRF() ?>
                <input type="hidden" name="accion" id="categoriaAccion" value="crear">
                <input type="hidden" name="id" id="categoriaId" value="">

                <div class="modal-header" style="background:#00a65a; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="tituloCategoria">Nueva categoría</h4>
                </div>

                <div class="modal-body">
                    <div class="form-group">
                        <label>Nombre de la categoría</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-tags"></i></span>
                            <input type="text" class="form-control" name="nombre" id="categoriaNombre"
                                maxlength="80" required placeholder="EJ: BEBIDAS">
                        </div>
                        <p class="text-danger" id="errorCategoriaNombre"></p>
                    </div>

                    <div class="form-group" id="grupoEstadoCategoria" style="display:none">
                        <label>Estado</label>
                        <select name="estado" class="form-control">
                            <option value="1">Activa</option>
                            <option value="0">Inactiva</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarCategoria">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
