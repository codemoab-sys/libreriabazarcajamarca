<?php
$categorias = ControladorCategorias::ctrListar(true, "");
$puedeAdministrar = tiene_acceso(["SuperAdministrador", "Administrador"]);
$resumen = ControladorProductos::ctrResumen();
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Productos
            <small>Catálogo de la librería</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Productos</li>
        </ol>
    </section>

    <section class="content">

        <!-- Tarjetas de resumen -->
        <div class="row">
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-aqua">
                    <div class="inner"><h3><?= (int)$resumen["total"] ?></h3><p>Productos</p></div>
                    <div class="icon"><i class="fa fa-th"></i></div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-green">
                    <div class="inner"><h3><?= (int)$resumen["activos"] ?></h3><p>Activos</p></div>
                    <div class="icon"><i class="fa fa-check"></i></div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-yellow">
                    <div class="inner"><h3><?= (int)$resumen["bajo_stock"] ?></h3><p>Bajo stock mínimo</p></div>
                    <div class="icon"><i class="fa fa-exclamation-triangle"></i></div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 col-xs-6">
                <div class="small-box bg-red">
                    <div class="inner"><h3>S/ <?= number_format((float)$resumen["valor_inventario"], 2) ?></h3>
                        <p>Valor del inventario</p></div>
                    <div class="icon"><i class="fa fa-money"></i></div>
                </div>
            </div>
        </div>

        <div class="box">
            <div class="box-header with-border">
                <?php if ($puedeAdministrar): ?>
                <button type="button" class="btn btn-default" id="btnNuevaCategoriaProducto">
                    <i class="fa fa-tags"></i> Categorías
                </button>
                <button type="button" class="btn btn-primary" id="btnNuevoProducto">
                    <i class="fa fa-plus"></i> Nuevo producto
                </button>
                <?php endif; ?>
                <div class="box-tools">
                    <span class="text-muted" id="infoPagina">Cargando...</span>
                </div>
            </div>

            <div class="box-body">
                <!-- Filtros -->
                <div class="row" style="margin-bottom:12px">
                    <div class="col-md-4">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fa fa-search"></i></span>
                            <input type="text" class="form-control" id="filtroBusqueda"
                                placeholder="Buscar por nombre, código o código de barras">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroCategoria">
                            <option value="">Todas las categorías</option>
                            <?php foreach ($categorias as $c): ?>
                            <option value="<?= (int)$c["id"] ?>"><?= h($c["nombre"]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select class="form-control" id="filtroEstado">
                            <option value="">Todos</option>
                            <option value="1">Activos</option>
                            <option value="0">Inactivos</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select class="form-control" id="filtroOrden">
                            <option value="nombre">Orden: Nombre (A-Z)</option>
                            <option value="nombre_desc">Orden: Nombre (Z-A)</option>
                            <option value="codigo">Orden: Código</option>
                            <option value="stock">Orden: Menor stock</option>
                            <option value="precio">Orden: Menor precio</option>
                            <option value="precio_desc">Orden: Mayor precio</option>
                            <option value="reciente">Orden: Más recientes</option>
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped" width="100%">
                        <thead>
                            <tr>
                                <th style="width:60px">Img</th>
                                <th style="width:110px">Código</th>
                                <th style="width:130px">Barras</th>
                                <th>Nombre</th>
                                <th style="width:150px">Categoría</th>
                                <th style="width:120px" class="text-center">Presentaciones</th>
                                <th style="width:90px" class="text-right">Stock</th>
                                <th style="width:100px" class="text-right">Costo</th>
                                <th style="width:100px" class="text-right">P. Venta</th>
                                <th style="width:90px">Estado</th>
                                <th style="width:150px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tablaProductos">
                            <tr><td colspan="11" class="text-center text-muted">Cargando productos...</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="text-center">
                    <ul class="pagination" id="paginacionProductos"></ul>
                </div>
            </div>
        </div>

    </section>
</div>

<!--=====================================
MODAL PRODUCTO (crear / editar)
=====================================-->
<div id="modalProducto" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formProducto" enctype="multipart/form-data">
                <?= campoCSRF() ?>
                <input type="hidden" name="accion" id="productoAccion" value="crear">
                <input type="hidden" name="id" id="productoId" value="">
                <input type="hidden" name="imagenActual" id="productoImagenActual" value="">

                <div class="modal-header" style="background:#00a65a; color:white">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" id="tituloProducto">Nuevo producto</h4>
                </div>

                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-8">

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Código interno *</label>
                                        <input type="text" class="form-control" name="codigo" id="productoCodigo"
                                            maxlength="30" required>
                                        <p class="text-danger" data-error="codigo"></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Código de barras</label>
                                        <input type="text" class="form-control" name="codigo_barras"
                                            id="productoBarras" maxlength="20" placeholder="EAN-13 / EAN-8">
                                        <p class="text-danger" data-error="codigo_barras"></p>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Nombre *</label>
                                <input type="text" class="form-control" name="nombre" id="productoNombre"
                                    maxlength="150" required>
                                <p class="text-danger" data-error="nombre"></p>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Categoría</label>
                                        <select class="form-control" name="id_categoria" id="productoCategoria">
                                            <option value="">Sin categoría</option>
                                            <?php foreach ($categorias as $c): ?>
                                            <option value="<?= (int)$c["id"] ?>"><?= h($c["nombre"]) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Marca</label>
                                        <input type="text" class="form-control" name="marca" maxlength="60">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Precio compra (S/) *</label>
                                <input type="number" step="0.01" min="0" class="form-control"
                                    name="precio_compra" id="productoPrecioCompra" value="0">
                                <p class="help-block">Precio de la última compra (con IGV).</p>
                                <p class="text-danger" data-error="precio_compra"></p>
                            </div>
                        </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Precio venta con IGV (S/) *</label>
                                        <input type="number" step="0.01" min="0" class="form-control"
                                            name="precio_venta" id="productoPrecioVenta" value="0">
                                        <p class="text-danger" data-error="precio_venta"></p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Stock mínimo</label>
                                        <input type="number" step="0.001" min="0" class="form-control"
                                            name="stock_minimo" id="productoStockMinimo" value="0">
                                        <p class="text-danger" data-error="stock_minimo"></p>
                                    </div>
                                </div>
                            </div>

                            <div class="row" id="grupoStockInicial">
                                <div class="col-md-4" id="colStockInicial">
                                    <div class="form-group">
                                        <label>Stock inicial</label>
                                        <input type="number" step="0.001" min="0" class="form-control"
                                            name="stock" id="productoStock" value="0">
                                        <p class="text-danger" data-error="stock"></p>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Unidad de medida</label>
                                        <select class="form-control" name="unidad_medida" id="productoUnidad">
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
                                        <p class="text-danger" data-error="unidad_medida"></p>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Afectación al IGV</label>
                                        <select class="form-control" name="tipo_igv" id="productoTipoIgv">
                                            <option value="1">1 - Gravado (operación onerosa)</option>
                                            <option value="8">8 - Exonerado</option>
                                            <option value="9">9 - Inafecto</option>
                                        </select>
                                        <p class="text-danger" data-error="tipo_igv"></p>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Código producto SUNAT</label>
                                        <input type="text" class="form-control" name="codigo_producto_sunat"
                                            maxlength="8" placeholder="Opcional (8 dígitos)">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Estado</label>
                                        <select class="form-control" name="estado" id="productoEstado">
                                            <option value="1">Activo</option>
                                            <option value="0">Inactivo</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Descripción</label>
                                <textarea class="form-control" name="descripcion" id="productoDescripcion"
                                    rows="2" maxlength="500"></textarea>
                            </div>

                            <!-- LISTADO DE PRECIOS (presentaciones opcionales).
                                 Un solo precio por presentacion, con IGV. -->
                            <div class="form-group" id="grupoPresentaciones">
                                <style>
                                    #grupoPresentaciones .lp-titulo { font-size:14px; font-weight:600; display:block; margin-bottom:4px; }
                                    #grupoPresentaciones .lp-ayuda { font-size:12px; color:#777; margin:0 0 10px; }
                                    #grupoPresentaciones .lp-grid {
                                        display:grid;
                                        grid-template-columns:24px minmax(110px,1fr) minmax(110px,1fr) minmax(90px,.8fr) 38px;
                                        gap:10px;
                                        align-items:center;
                                    }
                                    #grupoPresentaciones .lp-encabezado {
                                        font-size:12px; font-weight:600; color:#444; padding:0 4px 6px;
                                    }
                                    #grupoPresentaciones .lp-list { display:flex; flex-direction:column; gap:8px; margin-bottom:10px; }
                                    #grupoPresentaciones .lp-fila {
                                        border:1px solid #e6e2d2; border-radius:6px; padding:8px; background:#fff;
                                    }
                                    #grupoPresentaciones .lp-toggle {
                                        border:0; background:none; padding:0; width:24px; height:30px; color:#444;
                                    }
                                    #grupoPresentaciones .lp-toggle .fa { transition:transform .15s; }
                                    #grupoPresentaciones .lp-fila.abierta .lp-toggle .fa { transform:rotate(90deg); }
                                    #grupoPresentaciones .lp-detalle { display:none; padding:10px 4px 2px 34px; }
                                    #grupoPresentaciones .lp-fila.abierta .lp-detalle { display:block; }
                                    #grupoPresentaciones .lp-detalle label { font-size:12px; font-weight:600; margin-bottom:4px; display:block; }
                                    #grupoPresentaciones .lp-detalle input { max-width:260px; }
                                    #grupoPresentaciones .lp-grid input.form-control,
                                    #grupoPresentaciones .lp-grid select.form-control,
                                    #grupoPresentaciones .lp-detalle input.form-control {
                                        background:#fdfcf7; border-color:#e3ddc7; border-radius:6px; box-shadow:none;
                                    }
                                    #grupoPresentaciones .lp-eliminar { border-radius:6px; }
                                    #grupoPresentaciones .lp-agregar {
                                        border:1px dashed #cfc9b4; background:#fdfcf7; color:#777; border-radius:8px; padding:10px;
                                    }
                                    #grupoPresentaciones .lp-scroll { overflow-x:auto; }
                                    #grupoPresentaciones .lp-encabezado,
                                    #grupoPresentaciones .lp-list { min-width:520px; }
                                </style>
                                <span class="lp-titulo">Listado de precios
                                    <i class="fa fa-info-circle" title="Una fila por presentación. El precio incluye IGV."></i>
                                </span>
                                <p class="lp-ayuda">
                                    Si el producto se vende en varias presentaciones (ej. X CUARTO, X MEDIA, CIENTO).
                                    El stock sigue en unidades base. Si no agrega ninguna, se vende solo en unidad base.
                                </p>
                                <div class="lp-scroll">
                                    <div class="lp-grid lp-encabezado">
                                        <span></span>
                                        <span>Unidad</span>
                                        <span>Descripción</span>
                                        <span>Factor <i class="fa fa-info-circle"
                                            title="Cantidad de unidades base que equivale la presentación."></i></span>
                                        <span></span>
                                    </div>
                                    <div id="tablaPresentaciones" class="lp-list"></div>
                                </div>
                                <button type="button" class="btn btn-default btn-block lp-agregar"
                                    id="btnAgregarPresentacion">
                                    <i class="fa fa-plus-circle"></i> Agregar lista de precios
                                </button>
                                <p class="text-danger" data-error="presentaciones"></p>
                            </div>

                        </div>

                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Imagen del producto</label>
                                <div class="text-center" style="border:1px dashed #ddd; padding:10px; border-radius:4px">
                                    <img id="previewImagen" src="<?= versionarRecurso('vistas/img/productos/default/anonymous.png') ?>"
                                        alt="preview" style="max-width:100%; max-height:180px">
                                </div>
                                <input type="file" name="imagen" id="productoImagen" accept="image/jpeg,image/png,image/webp"
                                    style="margin-top:8px">
                                <p class="help-block">
                                    JPG, PNG o WebP. Fotos grandes: optimización automática a máx. 1080 px y 2 MB.
                                </p>
                                <p class="text-danger" data-error="imagen"></p>
                                <button type="button" class="btn btn-xs btn-warning" id="btnQuitarImagen"
                                    style="display:none">
                                    <i class="fa fa-trash"></i> Quitar imagen actual
                                </button>
                            </div>

                            <!-- GALERIA (solo al editar un producto existente) -->
                            <div class="form-group" id="grupoGaleria" style="display:none">
                                <label>Galería de imágenes</label>
                                <div id="galeriaImagenes" class="row"></div>
                                <input type="file" id="productoImagenExtra"
                                    accept="image/jpeg,image/png,image/webp" style="display:none">
                                <button type="button" class="btn btn-xs btn-default" id="btnAgregarImagen">
                                    <i class="fa fa-plus"></i> Agregar imagen
                                </button>
                                <p class="help-block">
                                    Máximo 8 imágenes; las fotos grandes se optimizan a máx. 1080 px y 2 MB.
                                    La imagen marcada como portada se muestra en el catálogo y en el punto de venta.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success" id="btnGuardarProducto">Guardar producto</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!--=====================================
MODAL VISTA AMPLIADA
=====================================-->
<!-- MODAL PRESENTACIONES DEL PRODUCTO -->
<div id="modalPresentaciones" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#00c0ef;color:#fff">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="tituloPresentaciones">Presentaciones</h4>
            </div>
            <div class="modal-body" id="detallePresentaciones"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<div id="modalVerImagen" class="modal fade" role="dialog">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <div class="producto-imagen-modal-heading">
                    <h4 class="modal-title" id="tituloImagenProducto">Imagen</h4>
                    <?php if ($puedeAdministrar): ?>
                    <div class="btn-group">
                        <button type="button" class="btn btn-primary btn-sm" id="btnImagenDesdeArchivos">
                            <i class="fa fa-folder-open"></i> Subir imagen
                        </button>
                        <button type="button" class="btn btn-success btn-sm" id="btnTomarFotoProducto">
                            <i class="fa fa-camera"></i> Tomar foto
                        </button>
                    </div>
                    <input type="file" id="archivoImagenProducto" accept="image/jpeg,image/png,image/webp"
                        class="sr-only">
                    <input type="file" id="capturaImagenProducto" accept="image/jpeg,image/png,image/webp"
                        capture="environment" class="sr-only">
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-body text-center">
                <img id="imagenAmpliada" src="" alt="" class="producto-imagen-ampliada">
            </div>
        </div>
    </div>
</div>
