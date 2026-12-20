<?php
$puedeGestionar = tiene_acceso(["SuperAdministrador", "Administrador", "Almacen"]);
$puedeCrearProducto = tiene_acceso(["SuperAdministrador", "Administrador", "Ventas", "Almacen"]);
$meta = ControladorCompras::ctrMetadatos();
$editarId = (int)($_GET["editar"] ?? 0);
$categoriasProducto = [];
foreach (ModeloCategorias::mdlListar(true) as $categoria) {
    $categoriasProducto[] = ["id" => (int)$categoria["id"], "nombre" => $categoria["nombre"]];
}
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper modulo-compras">
    <section class="content-header">
        <h1>
            <?= $editarId > 0 ? "Editar compra" : "Nueva compra" ?>
            <small><?= $editarId > 0 ? "Corrige el borrador antes de registrarlo" : "Ingreso de mercadería a proveedores" ?></small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li><a href="compras">Compras</a></li>
            <li class="active"><?= $editarId > 0 ? "Editar" : "Nueva" ?></li>
        </ol>
    </section>

    <section class="content">

        <?php if (!$puedeGestionar): ?>
        <div class="callout callout-warning">
            <h4>Sin permisos</h4>
            <p>Tu perfil no tiene acceso a la gestión de compras.</p>
            <p><a href="compras" class="btn btn-default btn-sm">Volver al historial</a></p>
        </div>
        <?php else: ?>

        <div class="box box-primary compra-formulario">
            <div class="box-header with-border">
                <h3 class="box-title" id="tituloFormularioCompra">
                    <?= $editarId > 0 ? "Editar compra #" . $editarId : "Registrar compra" ?>
                </h3>
                <div class="box-tools">
                    <a href="compras" class="btn btn-default btn-sm">
                        <i class="fa fa-arrow-left"></i> Volver al historial
                    </a>
                </div>
            </div>

            <form id="formCompra">
                <?= campoCSRF() ?>
                <input type="hidden" name="id" id="compraId" value="<?= $editarId ?>">

                <div class="box-body">

                    <div class="alert alert-info" id="avisoBorradorLocal" style="display:none">
                        <button type="button" class="close" data-dismiss="alert" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                        <i class="fa fa-history"></i>
                        <strong>Se recuperó un borrador sin guardar</strong>
                        <small class="text-muted fecha-borrador"></small>.
                        <a href="#" id="btnDescartarBorrador" style="text-decoration:underline">
                            Descartarlo y empezar de cero
                        </a>
                    </div>

                    <div class="row">
                        <div class="col-xs-12 col-sm-3 col-md-3">
                            <div class="form-group">
                                <label for="compraTipo">Tipo de documento</label>
                                <select class="form-control" name="tipo_comprobante" id="compraTipo">
                                    <?php foreach ($meta["tipos_comprobante"] as $tipo): ?>
                                    <option value="<?= h($tipo) ?>"><?= h(ucfirst(strtolower(str_replace("_", " ", $tipo)))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-xs-6 col-sm-2 col-md-2">
                            <div class="form-group">
                                <label for="compraSerie">Serie</label>
                                <input type="text" class="form-control" name="serie"
                                    id="compraSerie" maxlength="10" placeholder="F001"
                                    autocomplete="off">
                            </div>
                        </div>
                        <div class="col-xs-6 col-sm-3 col-md-3">
                            <div class="form-group">
                                <label for="compraNumero">Número</label>
                                <input type="text" class="form-control" name="numero"
                                    id="compraNumero" maxlength="20" placeholder="000123"
                                    autocomplete="off">
                                <span class="help-block text-red" data-error="numero_comprobante"></span>
                            </div>
                        </div>
                        <div class="col-xs-12 col-sm-4 col-md-4">
                            <div class="form-group">
                                <label for="compraFecha">Fecha <span class="text-red">*</span></label>
                                <input type="date" class="form-control" name="fecha" id="compraFecha"
                                    value="<?= date('Y-m-d') ?>" required>
                                <span class="help-block text-red" data-error="fecha"></span>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-xs-12 col-sm-6 col-md-6">
                            <div class="form-group">
                                <label for="selectProveedor">
                                    Proveedor <span class="text-red">*</span>
                                    <?php if ($puedeGestionar): ?>
                                    <button type="button" class="btn btn-link"
                                        id="btnNuevoProveedorCompra" title="Agregar nuevo proveedor"
                                        style="background:transparent;border:0;box-shadow:none;color:#3c8dbc;padding:0 4px;margin-left:6px">
                                        <i class="fa fa-plus"></i> Nuevo Proveedor
                                    </button>
                                    <?php endif; ?>
                                </label>
                                <select class="form-control" name="id_proveedor" id="selectProveedor" required>
                                    <option value="">Seleccione...</option>
                                </select>
                                <span class="help-block text-red" data-error="id_proveedor"></span>
                            </div>
                        </div>
                        <div class="col-xs-12 col-sm-6 col-md-3">
                            <div class="form-group">
                                <label for="compraFormaPago">Forma de pago</label>
                                <select class="form-control" name="forma_pago" id="compraFormaPago">
                                    <?php foreach ($meta["formas_pago"] as $forma): ?>
                                    <option value="<?= h($forma) ?>"><?= h(ucfirst(strtolower(str_replace("_", " ", $forma)))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-xs-12 col-sm-12 col-md-3">
                            <div class="form-group">
                                <label for="compraObservaciones">Observaciones</label>
                                <input type="text" class="form-control" name="observaciones"
                                    id="compraObservaciones" maxlength="255" placeholder="Opcional">
                            </div>
                        </div>
                    </div>

                    <hr>

                    <div class="row">
                        <div class="col-xs-12 col-md-8">
                            <div class="form-group">
                                <label for="buscarProductoCompra">
                                    Agregar producto <span class="text-red">*</span>
                                    <?php if ($puedeCrearProducto): ?>
                                    <button type="button" class="btn btn-link"
                                        id="btnNuevoProductoPOS" title="Registrar un producto nuevo"
                                        style="background:transparent;border:0;box-shadow:none;color:#3c8dbc;padding:0 4px;margin-left:6px">
                                        <i class="fa fa-plus"></i> Nuevo Producto
                                    </button>
                                    <?php endif; ?>
                                </label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="buscarProductoCompra"
                                        placeholder="Escanear código o escribir nombre..." autocomplete="off">
                                    <span class="input-group-btn">
                                        <button class="btn btn-default" type="button" id="btnBuscarProducto">
                                            <i class="fa fa-search"></i>
                                        </button>
                                    </span>
                                </div>
                                <div class="list-group" id="resultadosProducto" style="max-height:220px; overflow:auto; display:none"></div>
                            </div>
                        </div>
                        <div class="col-xs-12 col-md-4 text-right">
                            <span class="text-muted" id="avisoIgv">
                                Precios con IGV incluido (<?= rtrim(rtrim(number_format((float)$meta["porcentaje_igv"], 2, ".", ""), "0"), ".") ?>%)
                            </span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-condensed" width="100%">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th style="width:110px" class="text-right">Cantidad</th>
                                    <th style="width:120px" class="text-right">Costo U.</th>
                                    <th style="width:110px" class="text-right">Descuento</th>
                                    <th style="width:120px" class="text-right">Importe</th>
                                    <th style="width:50px"></th>
                                </tr>
                            </thead>
                            <tbody id="detalleCompra">
                                <tr id="filaVacia"><td colspan="6" class="text-center text-muted">Sin productos agregados.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <span class="help-block text-red" data-error="detalle"></span>

                    <div class="row">
                        <div class="col-xs-12 col-md-6">
                            <p class="text-muted" id="infoItemsCompra">0 productos</p>
                        </div>
                        <div class="col-xs-12 col-md-6">
                            <table class="table table-condensed text-right" style="margin-bottom:0">
                                <tr><td>Subtotal</td><td class="text-bold" id="totSubtotal">S/ 0.00</td></tr>
                                <tr><td>IGV (<?= rtrim(rtrim(number_format((float)$meta["porcentaje_igv"], 2, ".", ""), "0"), ".") ?>%)</td><td class="text-bold" id="totIgv">S/ 0.00</td></tr>
                                <tr><td class="text-bold">TOTAL</td><td class="text-bold text-green" id="totTotal">S/ 0.00</td></tr>
                            </table>
                        </div>
                    </div>

                </div>

                <div class="box-footer">
                    <a href="compras" class="btn btn-default" id="btnCancelarCompra">
                        <i class="fa fa-times"></i> Cancelar
                    </a>
                    <div class="pull-right">
                        <button type="submit" class="btn btn-default" id="btnGuardarBorrador">
                            <i class="fa fa-save"></i> Guardar borrador
                        </button>
                        <button type="button" class="btn btn-success" id="btnGuardarRegistrar">
                            <i class="fa fa-check"></i> Guardar y registrar
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <?php endif; ?>

    </section>
</div>

<?php if ($puedeCrearProducto): ?>
<?php include __DIR__ . "/_modal_producto.php"; ?>
<?php endif; ?>

<!--=====================================
MODAL: NUEVO PROVEEDOR (desde la compra)
======================================-->
<div id="modalNuevoProveedor" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formNuevoProveedorCompra">
                <?= campoCSRF() ?>
                <div class="modal-header" style="background:#3c8dbc; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Nuevo proveedor</h4>
                </div>
                <div class="modal-body">
                    <p class="text-muted" style="margin-top:-5px">
                        Ingresa el RUC o DNI y pulsa <strong>Buscar</strong> para completar
                        los datos automáticamente.
                    </p>

                    <div class="row">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="proveedorTipoDocN">Tipo de documento <span class="text-red">*</span></label>
                                <select class="form-control" name="tipo_documento" id="proveedorTipoDocN" required>
                                    <option value="6">RUC</option>
                                    <option value="1">DNI</option>
                                    <option value="00">Documentos diversos</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group">
                                <label for="proveedorDocumentoN">Número <span class="text-red">*</span></label>
                                <div class="input-group">
                                    <input type="text" class="form-control" name="numero_documento"
                                        id="proveedorDocumentoN" maxlength="15" autocomplete="off"
                                        placeholder="Ej: 20123456789">
                                    <span class="input-group-btn">
                                        <button type="button" class="btn btn-info" id="btnConsultarProveedorN">
                                            <i class="fa fa-search"></i> Buscar
                                        </button>
                                    </span>
                                </div>
                                <span class="help-block text-red" data-error="numero_documento"></span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label for="proveedorRazonSocialN">Razón social / nombre <span class="text-red">*</span></label>
                                <input type="text" class="form-control" name="razon_social"
                                    id="proveedorRazonSocialN" maxlength="120" required>
                                <span class="help-block text-red" data-error="razon_social"></span>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="proveedorDireccionN">Dirección</label>
                                <input type="text" class="form-control" name="direccion"
                                    id="proveedorDireccionN" maxlength="150">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="proveedorTelefonoN">Teléfono</label>
                                <input type="text" class="form-control" name="telefono"
                                    id="proveedorTelefonoN" maxlength="20">
                                <span class="help-block text-red" data-error="telefono"></span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label for="proveedorEmailN">Correo</label>
                                <input type="email" class="form-control" name="email"
                                    id="proveedorEmailN" maxlength="100">
                                <span class="help-block text-red" data-error="email"></span>
                            </div>
                        </div>
                    </div>

                    <p class="text-danger" id="errorProveedorN"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarProveedorN">
                        <i class="fa fa-check"></i> Guardar proveedor
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.tienePerfilCompras = <?= json_encode($puedeGestionar) ?>;
    window.tienePerfilAnularCompras = <?= json_encode(tiene_acceso(["SuperAdministrador", "Administrador"])) ?>;
    window.COMPRAS_IGV = <?= json_encode((float)$meta["porcentaje_igv"]) ?>;
    window.COMPRAS_EDITAR_ID = <?= json_encode($editarId) ?>;
    window.POS_PUEDE_CREAR_PRODUCTO = <?= json_encode($puedeCrearProducto) ?>;
</script>
