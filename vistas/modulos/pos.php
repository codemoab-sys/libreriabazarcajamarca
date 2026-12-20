<?php
$puedeVender = tiene_acceso(["SuperAdministrador", "Administrador", "Ventas", "Caja"]);
$puedeAnular = tiene_acceso(["SuperAdministrador", "Administrador", "Ventas"]);
$puedeCrearCliente = tiene_acceso(["SuperAdministrador", "Administrador", "Ventas"]);
$puedeCrearProducto = tiene_acceso(["SuperAdministrador", "Administrador", "Ventas"]);
$meta = ControladorPOS::ctrMetadatos();
$cajaAbierta = (int)$meta["caja_abierta"] > 0;
$nubefactEntorno = strtoupper((string)ModeloConfiguracion::mdlObtener("nubefact_entorno", "demo"));
$nubefactRuta = trim((string)ModeloConfiguracion::mdlObtener("nubefact_ruta", ""));
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content" style="padding-top:10px">

        <?php if (!$puedeVender): ?>
        <div class="callout callout-warning">
            <h4>Sin permisos</h4>
            <p>Tu perfil no permite registrar ventas.</p>
        </div>
        <?php endif; ?>

        <?php if ($puedeVender && !$cajaAbierta): ?>
        <div class="callout callout-danger">
            <h4>Caja cerrada</h4>
            <p>No se pueden registrar ventas sin una apertura de caja.
                <a href="caja" class="btn btn-danger btn-xs" style="margin-left:8px">
                    <i class="fa fa-unlock-alt"></i> Abrir caja
                </a>
            </p>
        </div>
        <?php endif; ?>

        <div class="nav-tabs-custom">
            <ul class="nav nav-tabs pull-right">
                <li class="active"><a href="#tabVenta" data-toggle="tab">Venta</a></li>
                <li><a href="#tabHistorial" data-toggle="tab">Historial</a></li>
                <li class="pull-left header"><i class="fa fa-shopping-cart"></i> Punto de venta</li>
            </ul>

            <div class="tab-content">

                <!--=====================================
                TAB: VENTA
                ======================================-->
                <div class="tab-pane active" id="tabVenta">

                    <div class="row pos-layout">
                        <div class="col-md-7 pos-productos">
                            <div class="form-group">
                                <div class="input-group input-group-lg">
                                    <span class="input-group-addon"><i class="fa fa-search"></i></span>
                                    <input type="text" class="form-control" id="buscarProductoPOS"
                                        placeholder="<?= $cajaAbierta && $puedeVender ? 'Escanear código de barras o escribir el nombre...' : (!$cajaAbierta ? 'Abre la caja para escanear productos' : 'Tu perfil no permite registrar ventas') ?>"
                                        <?= ($cajaAbierta && $puedeVender) ? '' : 'title="' . (!$cajaAbierta ? 'Abre la caja para poder escanear productos' : 'Tu perfil no permite registrar ventas') . '"' ?>
                                        autocomplete="off" <?= ($cajaAbierta && $puedeVender) ? '' : 'disabled' ?>>
                                    <span class="input-group-btn">
                                        <button class="btn btn-default" type="button" id="btnBuscarPOS">Buscar</button>
                                    </span>
                                    <?php if ($puedeCrearProducto): ?>
                                    <span class="input-group-btn">
                                        <button class="btn btn-link" type="button" id="btnNuevoProductoPOS"
                                            title="Registrar un producto nuevo"
                                            style="background:transparent;border:0;box-shadow:none;color:#00a65a">
                                            <i class="fa fa-plus"></i> Agregar producto
                                        </button>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div id="resultadosPOS" class="row pos-product-results"></div>
                        </div>

                        <div class="col-md-5 pos-venta">
                            <div class="box box-solid pos-carrito">
                                <div class="box-header with-border">
                                    <h3 class="box-title"><i class="fa fa-shopping-cart"></i> Carrito</h3>
                                    <div class="box-tools">
                                        <button type="button" class="btn btn-xs btn-danger" id="btnVaciarCarrito">
                                            <i class="fa fa-trash"></i> Vaciar
                                        </button>
                                    </div>
                                </div>
                                <div class="box-body no-padding">
                                    <div class="table-responsive">
                                        <table class="table table-hover" width="100%">
                                            <thead>
                                                <tr>
                                                    <th>Producto</th>
                                                    <th class="text-right">Precio<?= $meta["puede_editar_precio"] ? '' : ' <i class="fa fa-lock text-muted" title="Tu perfil no puede modificar el precio"></i>' ?></th>
                                                    <th class="text-center">Cant.</th>
                                                    <th class="text-right">Desc.</th>
                                                    <th class="text-right">Importe</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody id="carritoPOS">
                                                <tr><td colspan="6" class="text-center text-muted" style="padding:24px">
                                                    Carrito vacío. Busca un producto para empezar.
                                                </td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <div class="pos-carrito-totales" aria-label="Resumen del carrito">
                                <table class="table table-condensed">
                                    <tr>
                                        <td>Subtotal</td>
                                        <td class="text-right" id="posCarritoSubtotal">S/ 0.00</td>
                                    </tr>
                                    <tr>
                                        <td>IGV (<?= rtrim(rtrim(number_format(porcentajeIgv(), 2, ".", ""), "0"), ".") ?>%)</td>
                                        <td class="text-right" id="posCarritoIgv">S/ 0.00</td>
                                    </tr>
                                    <tr class="pos-carrito-total">
                                        <td class="text-bold">TOTAL</td>
                                        <td class="text-bold text-right" id="posCarritoTotal">S/ 0.00</td>
                                    </tr>
                                </table>
                            </div>

                            <button type="button" class="btn btn-success btn-lg btn-block pos-btn-pagar"
                                id="btnAbrirPagoPOS" disabled>
                                <i class="fa fa-credit-card"></i> Pagar
                            </button>
                        </div>
                    </div>

                </div>

                <!--=====================================
                TAB: HISTORIAL
                ======================================-->
                <div class="tab-pane" id="tabHistorial">

                    <div class="row" style="margin-bottom:10px">
                        <div class="col-md-3 col-sm-6">
                            <input type="text" class="form-control" id="filtroBusquedaVenta"
                                placeholder="Buscar por código o cliente">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <select class="form-control" id="filtroEstadoVenta">
                                <option value="">Todos los estados</option>
                                <option value="CONFIRMADA">Confirmadas</option>
                                <option value="ANULADA">Anuladas</option>
                            </select>
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <input type="date" class="form-control" id="filtroDesdeVenta">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <input type="date" class="form-control" id="filtroHastaVenta">
                        </div>
                        <div class="col-md-3 col-sm-6">
                            <button type="button" class="btn btn-default" id="btnFiltrarVentas">
                                <i class="fa fa-filter"></i> Filtrar
                            </button>
                            <button type="button" class="btn btn-default" id="btnLimpiarVentas" title="Limpiar">
                                <i class="fa fa-eraser"></i>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped" width="100%">
                            <thead>
                                <tr>
                                    <th style="width:130px">Código</th>
                                    <th style="width:150px">Documento</th>
                                    <th style="width:130px">Fecha</th>
                                    <th>Cliente</th>
                                    <th style="width:150px">Pagos</th>
                                    <th style="width:70px" class="text-center">Ítems</th>
                                    <th style="width:110px" class="text-right">Total</th>
                                    <th style="width:110px">Estado</th>
                                    <th style="width:130px">Cajero</th>
                                    <th style="width:170px" class="text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="tablaVentas">
                                <tr><td colspan="10" class="text-center text-muted">Cargando ventas...</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="row">
                        <div class="col-md-6 text-left"><span class="text-muted" id="infoVentas"></span></div>
                        <div class="col-md-6 text-right"><ul class="pagination" id="paginacionVentas"></ul></div>
                    </div>

                </div>

            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL: RESUMEN Y PAGO POS
=====================================-->
<!-- data-backdrop="static": no se cierra al hacer clic fuera;
     data-keyboard="false": la tecla Esc tampoco cierra.
     Solo se cierra con la X o el boton Cancelar/Cerrar. -->
<div id="modalPagoPOS" class="modal fade" role="dialog" aria-labelledby="tituloPagoPOS"
    data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-green">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title" id="tituloPagoPOS"><i class="fa fa-credit-card"></i> Pago</h4>
            </div>
            <div class="modal-body">
                <span class="help-block text-red" data-error="detalle"></span>
                <table class="table table-condensed">
                    <tr class="success">
                        <td class="text-bold">TOTAL A PAGAR</td>
                        <td class="text-bold text-right" id="posTotal" style="font-size:20px">S/ 0.00</td>
                    </tr>
                </table>

                <div class="form-group">
                    <label>Documento de venta</label>
                    <input type="hidden" id="comprobantePOS" value="">
                    <div class="pos-tipo-comprobante" role="group" aria-label="Tipo de comprobante">
                        <button type="button" class="btn btn-default" data-comprobante="NOTA"
                            aria-pressed="false"><i class="fa fa-file-text-o"></i> Nota de venta</button>
                        <button type="button" class="btn btn-default" data-comprobante="BOLETA"
                            aria-pressed="false"><i class="fa fa-file-o"></i> Boleta</button>
                        <button type="button" class="btn btn-default" data-comprobante="FACTURA"
                            aria-pressed="false"><i class="fa fa-file-pdf-o"></i> Factura</button>
                    </div>
                    <span class="help-block text-red" data-error="comprobante"></span>
                    <p class="help-block" id="ayudaComprobantePOS">
                        Selecciona el tipo de comprobante.
                    </p>
                    <?php if ($nubefactEntorno === 'DEMO'): ?>
                    <p class="help-block text-warning">
                        <i class="fa fa-info-circle"></i> Entorno DEMO: boletas y facturas se envían a la OSE de prueba (sin validez ante SUNAT).
                    </p>
                    <?php endif; ?>
                    <?php if ($nubefactRuta === ''): ?>
                    <p class="help-block text-danger">
                        <i class="fa fa-exclamation-triangle"></i> Falta configurar la URL y el token de la OSE en Configuración.
                    </p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Cliente</label>
                    <div class="pos-cliente-fila">
                        <select class="form-control" id="clientePOS">
                            <option value="">Seleccione...</option>
                        </select>
                        <?php if ($puedeCrearCliente): ?>
                        <button type="button" class="btn btn-success" id="btnNuevoClientePOS"
                            title="Agregar nuevo cliente"><i class="fa fa-user-plus"></i></button>
                        <?php endif; ?>
                    </div>
                    <span class="help-block text-red" data-error="id_cliente"></span>
                </div>

                <hr style="margin-top:4px">

                <label>Forma de pago</label>
                <div id="pagosPOS"></div>
                <button type="button" class="btn btn-xs btn-default" id="btnAgregarPago">
                    <i class="fa fa-plus"></i> Dividir pago (otro método)
                </button>
                <span class="help-block text-red" data-error="pagos"></span>

                <div class="pos-pago-resumen" aria-live="polite">
                    <div class="pos-pago-tile">
                        <span>Pagado</span>
                        <strong id="posPagado">S/ 0.00</strong>
                    </div>
                    <div class="pos-pago-tile" id="tileRestante">
                        <span>Por cobrar</span>
                        <strong id="posRestante">S/ 0.00</strong>
                    </div>
                    <div class="pos-pago-tile" id="tileVuelto">
                        <span>Vuelto</span>
                        <strong id="posVuelto">S/ 0.00</strong>
                    </div>
                </div>

                <div class="form-group">
                    <label>Observación</label>
                    <input type="text" class="form-control" id="observacionPOS"
                        maxlength="255" placeholder="Opcional">
                </div>

                <p class="text-muted text-center" id="estadoBotonVenta"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Volver al carrito</button>
                <button type="button" class="btn btn-success btn-lg" id="btnConfirmarVenta"
                    <?= ($cajaAbierta && $puedeVender) ? '' : 'disabled' ?>>
                    <i class="fa fa-check"></i> Confirmar venta
                </button>
            </div>
        </div>
    </div>
</div>

<?php if ($puedeCrearProducto): $categoriasProducto = $meta["categorias"]; ?>
<?php include __DIR__ . "/_modal_producto.php"; ?>
<?php endif; ?>

<?php if ($puedeCrearCliente): ?>
<!--=====================================
NUEVO CLIENTE (desde el pago)
======================================-->
<div id="modalClientePOS" class="modal fade" role="dialog" style="z-index:1060">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title">Nuevo cliente</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>Tipo de documento</label>
                    <select class="form-control" id="nuevoClienteTipo">
                        <option value="1">DNI</option>
                        <option value="6">RUC</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Número de documento</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="nuevoClienteDoc" maxlength="11"
                            inputmode="numeric" autocomplete="off">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-info" id="btnConsultarClientePOS"
                                title="Consultar DNI/RUC"><i class="fa fa-search"></i></button>
                        </span>
                    </div>
                </div>
                <div class="form-group">
                    <label>Nombre o razón social *</label>
                    <input type="text" class="form-control" id="nuevoClienteNombre" maxlength="100">
                </div>
                <div class="form-group">
                    <label>Dirección</label>
                    <input type="text" class="form-control" id="nuevoClienteDireccion" maxlength="150">
                    <input type="hidden" id="nuevoClienteUbigeo">
                </div>
                <p class="text-danger" id="nuevoClienteError"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" id="btnGuardarClientePOS">
                    <i class="fa fa-check"></i> Agregar
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!--=====================================
SELECCION DE PRESENTACION (si el producto
tiene varias: millar, medio millar, etc.)
Se abre desde Agregar o desde el boton
"presentaciones" de la tarjeta.
=====================================-->
<div id="modalPresentacionPOS" class="modal fade" role="dialog" aria-labelledby="tituloPresentacionPOS">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header" style="background:#00a65a; color:white">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title" id="tituloPresentacionPOS">Elegir presentación</h4>
            </div>
            <div class="modal-body">
                <div id="opcionesPresentacionPOS"></div>
                <hr style="margin:8px 0">
                <button type="button" class="btn btn-xs btn-default" id="btnNuevaPresentacionPOS"
                    style="display:none">
                    <i class="fa fa-plus"></i> Nueva presentación
                </button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!--=====================================
NUEVA PRESENTACION (desde el selector del POS)
=====================================-->
<div id="modalNuevaPresentacionPOS" class="modal fade" role="dialog"
    aria-labelledby="tituloNuevaPresentacionPOS" style="z-index:1070">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header" style="background:#f39c12; color:white">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title" id="tituloNuevaPresentacionPOS">Nueva presentación</h4>
            </div>
            <div class="modal-body">
                <p class="text-muted" style="margin-bottom:10px">
                    Para: <strong id="npNombreProducto"></strong>
                </p>
                <div class="form-group">
                    <label for="npNombre">Nombre *</label>
                    <input type="text" class="form-control" id="npNombre" maxlength="30"
                        placeholder="Ej. MEDIO PAQUETE" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="npUnidad">Unidad NubeFact</label>
                    <select class="form-control" id="npUnidad">
                        <option value="NIU">NIU - Unidad (producto)</option>
                        <option value="ZZ">ZZ - Servicio</option>
                        <option value="KG">KG - Kilogramo</option>
                        <option value="GR">GR - Gramo</option>
                        <option value="L">L - Litro</option>
                        <option value="ML">ML - Mililitro</option>
                        <option value="CJA">CJA - Caja</option>
                        <option value="PAQ">PAQ - Paquete</option>
                        <option value="BOLSA">BOLSA - Bolsa</option>
                        <option value="DOC">DOC - Docena</option>
                        <option value="BOT">BOT - Botella</option>
                        <option value="UND">UND - Unidad (varia)</option>
                        <option value="GL">GL - Galón</option>
                    </select>
                    <p class="help-block">La unidad que irá en boleta/factura.</p>
                </div>
                <div class="row">
                    <div class="col-xs-6">
                        <div class="form-group">
                            <label for="npFactor">Unid. base *</label>
                            <input type="number" class="form-control" id="npFactor"
                                min="0.001" step="0.001" value="1">
                        </div>
                    </div>
                    <div class="col-xs-6">
                        <div class="form-group">
                            <label for="npPrecio">Precio con IGV (S/) *</label>
                            <input type="number" class="form-control" id="npPrecio"
                                min="0" step="0.01" value="0.00">
                        </div>
                    </div>
                </div>
                <p class="help-block">Cuántas unidades base representa y su precio (con IGV).</p>
                <p class="text-danger" id="npError"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" id="btnGuardarNuevaPresentacionPOS">
                    <i class="fa fa-check"></i> Agregar
                </button>
            </div>
        </div>
    </div>
</div>

<!--=====================================
MODAL: IMAGEN AMPLIADA DEL PRODUCTO
=====================================-->
<div id="modalImagenPOS" class="modal fade" role="dialog" aria-labelledby="modalImagenPOSLabel">
    <div class="modal-dialog modal-lg pos-image-dialog">
        <div class="modal-content pos-image-modal">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title" id="modalImagenPOSLabel">Producto</h4>
            </div>
            <div class="modal-body text-center">
                <img id="imagenAmpliadaPOS" src="" alt="" class="pos-image-full">
            </div>
        </div>
    </div>
</div>

<!--=====================================
MODAL: VER VENTA
=====================================-->
<div id="modalVerVenta" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#3c8dbc; color:white">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Detalle de venta</h4>
            </div>
            <div class="modal-body" id="cuerpoVerVenta"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!--=====================================
MODAL: ANULAR VENTA
=====================================-->
<div id="modalAnularVenta" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formAnularVenta">
                <?= campoCSRF() ?>
                <input type="hidden" name="id" id="anularVentaId" value="0">
                <div class="modal-header" style="background:#dd4b39; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title">Anular venta</h4>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        Se revertirá el inventario y se retirarán sus movimientos de caja.
                        Solo es posible si la caja sigue abierta.
                    </div>
                    <div class="form-group">
                        <label>Motivo <span class="text-red">*</span></label>
                        <input type="text" class="form-control" name="motivo" id="motivoAnulacionVenta"
                            maxlength="255" required placeholder="Ej: Error en la cobranza">
                        <span class="help-block text-red" data-error="motivo"></span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger" id="btnConfirmarAnularVenta">Anular venta</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.ID_USUARIO = <?= json_encode((int)($_SESSION["id"] ?? 0)) ?>;
    window.POS_PUEDE_VENDER = <?= json_encode($puedeVender) ?>;
    window.POS_PUEDE_ANULAR = <?= json_encode($puedeAnular) ?>;
    window.POS_CAJA_ABIERTA = <?= json_encode($cajaAbierta) ?>;
    window.POS_PUEDE_EDITAR_PRECIO = <?= json_encode(!empty($meta["puede_editar_precio"])) ?>;
    window.POS_PUEDE_CREAR_PRODUCTO = <?= json_encode($puedeCrearProducto) ?>;
</script>
