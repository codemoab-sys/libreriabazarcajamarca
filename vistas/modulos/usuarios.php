<?php
$puedeAdministrar = es_superadmin();
$listado = $puedeAdministrar ? ControladorUsuarios::ctrListar([]) : ["datos" => [], "total" => 0];
$perfiles = ControladorUsuarios::ctrPerfiles();
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Usuarios y acceso
            <small>Cuentas, perfiles y contraseñas</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Usuarios</li>
        </ol>
    </section>

    <section class="content">

        <!--========== MI CUENTA ==========-->
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-user-circle"></i> Mi cuenta</h3>
                <div class="box-tools pull-right">
                    <span class="label label-info"><?= h($_SESSION["perfil"] ?? "") ?></span>
                </div>
            </div>
            <div class="box-body">
                <dl class="dl-horizontal" style="max-width:420px;margin-bottom:0">
                    <dt>Usuario</dt><dd><?= h($_SESSION["usuario"] ?? "") ?></dd>
                    <dt>Nombre</dt><dd><?= h($_SESSION["nombre"] ?? "") ?></dd>
                    <dt>Perfil</dt><dd><?= h($_SESSION["perfil"] ?? "") ?></dd>
                </dl>
                <hr>
                <h4 style="margin-top:0">Cambiar contraseña</h4>
                <form id="formPassword" style="max-width:420px" novalidate>
                    <?= campoCSRF() ?>
                    <input type="hidden" name="accion" value="cambiarPassword">

                    <div class="form-group">
                        <label for="passwordActual">Contraseña actual</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="password_actual"
                                id="passwordActual" required autocomplete="current-password"
                                aria-describedby="errorPasswordActual">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default js-ver-password"
                                    data-target="#passwordActual" aria-label="Mostrar contraseña" title="Mostrar/ocultar">
                                    <i class="fa fa-eye"></i>
                                </button>
                            </span>
                        </div>
                        <p class="text-danger small" id="errorPasswordActual" role="alert"></p>
                    </div>

                    <div class="form-group">
                        <label for="passwordNueva">Nueva contraseña</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="password_nueva"
                                id="passwordNueva" required minlength="8" autocomplete="new-password"
                                aria-describedby="ayudaPasswordNueva errorPasswordNueva">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default js-ver-password"
                                    data-target="#passwordNueva" aria-label="Mostrar contraseña" title="Mostrar/ocultar">
                                    <i class="fa fa-eye"></i>
                                </button>
                            </span>
                        </div>
                        <div class="progress progress-xxs" style="margin:6px 0 2px">
                            <div class="progress-bar" id="barraFuerza" style="width:0"></div>
                        </div>
                        <p class="help-block small" id="ayudaPasswordNueva">Mínimo 8 caracteres. <span id="textoFuerza"></span></p>
                        <p class="text-danger small" id="errorPasswordNueva" role="alert"></p>
                    </div>

                    <div class="form-group">
                        <label for="passwordRepetir">Repetir nueva contraseña</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="passwordRepetir"
                                required minlength="8" autocomplete="new-password"
                                aria-describedby="errorPasswordRepetir">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default js-ver-password"
                                    data-target="#passwordRepetir" aria-label="Mostrar contraseña" title="Mostrar/ocultar">
                                    <i class="fa fa-eye"></i>
                                </button>
                            </span>
                        </div>
                        <p class="text-danger small" id="errorPasswordRepetir" role="alert"></p>
                    </div>

                    <button type="submit" class="btn btn-primary" id="btnCambiarPassword">
                        <i class="fa fa-key"></i> Cambiar contraseña
                    </button>
                </form>
            </div>
        </div>

        <!--========== ADMINISTRACION DE USUARIOS ==========-->
        <?php if ($puedeAdministrar): ?>
        <div class="box">
            <div class="box-header with-border">
                <button type="button" class="btn btn-primary" id="btnNuevoUsuario">
                    <i class="fa fa-plus"></i> Nuevo usuario
                </button>
                <div class="box-tools pull-right">
                    <span class="label label-default"><?= (int)$listado["total"] ?> usuarios</span>
                </div>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-search"></i></span>
                            <input type="text" class="form-control" id="buscarUsuario"
                                placeholder="Buscar por nombre o usuario">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroPerfil">
                            <option value="">Todos los perfiles</option>
                            <?php foreach ($perfiles as $p): ?>
                            <option value="<?= h($p) ?>"><?= h($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroEstado">
                            <option value="">Todos los estados</option>
                            <option value="1">Activos</option>
                            <option value="0">Inactivos</option>
                        </select>
                    </div>
                </div>

                <table class="table table-bordered table-striped" id="tablaUsuarios" style="margin-top:12px">
                    <thead>
                        <tr>
                            <th style="width:70px">#</th>
                            <th>Nombre</th>
                            <th>Usuario</th>
                            <th>Perfil</th>
                            <th style="width:120px">Estado</th>
                            <th style="width:150px">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyUsuarios">
                        <?php foreach ($listado["datos"] as $i => $u): ?>
                        <tr data-id="<?= (int)$u["id"] ?>">
                            <td><?= $i + 1 ?></td>
                            <td><?= h($u["nombre"]) ?></td>
                            <td><?= h($u["usuario"]) ?></td>
                            <td><span class="label label-info"><?= h($u["perfil"]) ?></span></td>
                            <td>
                                <?php if ((int)$u["estado"] === 1): ?>
                                <span class="label label-success">Activo</span>
                                <?php else: ?>
                                <span class="label label-default">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <button class="btn btn-primary btnEditarUsuario" data-id="<?= (int)$u["id"] ?>"
                                        title="Editar">
                                        <i class="fa fa-pencil"></i>
                                    </button>
                                    <button class="btn btn-warning btnEstadoUsuario" data-id="<?= (int)$u["id"] ?>"
                                        data-estado="<?= (int)$u["estado"] ?>"
                                        data-nombre="<?= h($u["nombre"]) ?>" title="Activar / Desactivar">
                                        <i class="fa fa-power-off"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($listado["datos"])): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">Todavia no hay usuarios registrados.</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

    </section>
</div>

<!--=====================================
MODAL USUARIO (crear / editar)
======================================-->
<div id="modalUsuario" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formUsuario">
                <?= campoCSRF() ?>
                <input type="hidden" name="accion" id="usuarioAccion" value="crear">
                <input type="hidden" name="id" id="usuarioId" value="">

                <div class="modal-header" style="background:#3c8dbc; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="tituloUsuario">Nuevo usuario</h4>
                </div>

                <div class="modal-body">
                    <div class="form-group">
                        <label>Nombre completo</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-user"></i></span>
                            <input type="text" class="form-control" name="nombre" id="usuarioNombre"
                                maxlength="100" required>
                        </div>
                        <p class="text-danger" id="errorUsuarioNombre"></p>
                    </div>

                    <div class="form-group">
                        <label>Usuario</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-at"></i></span>
                            <input type="text" class="form-control" name="usuario" id="usuarioLogin"
                                maxlength="50" required>
                        </div>
                        <p class="help-block">Solo letras, numeros, punto, guion y guion bajo.</p>
                        <p class="text-danger" id="errorUsuarioUsuario"></p>
                    </div>

                    <div class="form-group">
                        <label id="labelPasswordUsuario">Contraseña</label>
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-lock"></i></span>
                            <input type="password" class="form-control" name="password" id="usuarioPassword"
                                autocomplete="new-password">
                        </div>
                        <p class="help-block" id="ayudaPasswordUsuario">Minimo 8 caracteres.</p>
                        <p class="text-danger" id="errorUsuarioPassword"></p>
                    </div>

                    <div class="form-group">
                        <label>Perfil</label>
                        <select name="perfil" class="form-control" id="usuarioPerfil" required>
                            <?php foreach ($perfiles as $p): ?>
                            <option value="<?= h($p) ?>"><?= h($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-danger" id="errorUsuarioPerfil"></p>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarUsuario">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
