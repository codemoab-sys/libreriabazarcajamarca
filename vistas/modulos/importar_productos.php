<?php
$puedeImportar = tiene_acceso(ControladorImportarProductos::ROLES);
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Importar productos
            <small>Carga masiva del catálogo desde un archivo CSV</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li><a href="productos">Productos</a></li>
            <li class="active">Importar productos</li>
        </ol>
    </section>

    <section class="content">

        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-upload"></i> Cargar archivo CSV</h3>
                <div class="box-tools pull-right">
                    <a href="ajax/importar_productos.ajax.php?accion=plantilla" class="btn btn-default btn-sm">
                        <i class="fa fa-download"></i> Descargar plantilla
                    </a>
                </div>
            </div>
            <div class="box-body">
                <?php if (!$puedeImportar): ?>
                <div class="alert alert-warning">No tienes permisos para importar productos.</div>
                <?php else: ?>

                <p class="help-block">
                    El archivo debe tener una fila de encabezados y una fila por producto.
                    El separador puede ser <code>;</code> o <code>,</code> (se detecta solo).
                    Las categorias que no existan se crean automaticamente.
                </p>

                <div class="row">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label for="archivoCsv">Archivo CSV</label>
                            <input type="file" id="archivoCsv" accept=".csv,text/csv">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="button" class="btn btn-primary btn-block" id="btnAnalizarCsv">
                                <i class="fa fa-search"></i> Analizar archivo
                            </button>
                        </div>
                    </div>
                </div>

                <div id="avanceImportacion"></div>

                <!-- PREVISUALIZACION -->
                <div id="panelPrevia" style="display:none; margin-top:16px">
                    <div class="callout callout-info">
                        <h4>Previsualización</h4>
                        <p>
                            Filas analizadas: <strong id="totalFilas">0</strong> &nbsp;|&nbsp;
                            Validas para importar: <strong id="filasValidas">0</strong> &nbsp;|&nbsp;
                            Con errores: <strong id="filasConError">0</strong>
                        </p>
                    </div>

                    <div id="tablaErrores"></div>

                    <div class="table-responsive" id="tablaMuestra"></div>

                    <div class="box-footer">
                        <button type="button" class="btn btn-success" id="btnConfirmarImportacion">
                            <i class="fa fa-check"></i> Confirmar importación
                        </button>
                        <button type="button" class="btn btn-default" id="btnCancelarImportacion">
                            Descartar
                        </button>
                    </div>
                </div>

                <?php endif; ?>
            </div>
        </div>

        <!-- REFERENCIA DE COLUMNAS -->
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-question-circle"></i> Columnas del archivo</h3>
            </div>
            <div class="box-body table-responsive">
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th style="width:220px">Columna</th>
                            <th style="width:120px">Obligatoria</th>
                            <th>Descripción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td><code>codigo</code></td><td>Si</td><td>Código interno del producto, único. Si se omite se genera automáticamente.</td></tr>
                        <tr><td><code>nombre</code></td><td>Si</td><td>Nombre del producto.</td></tr>
                        <tr><td><code>precio_venta</code></td><td>Si</td><td>Precio de venta <strong>con IGV</strong> (2 decimales).</td></tr>
                        <tr><td><code>precio_compra</code></td><td>No</td><td>Costo de compra. Por defecto 0.</td></tr>
                        <tr><td><code>stock</code></td><td>No</td><td>Existencia inicial. Por defecto 0.</td></tr>
                        <tr><td><code>stock_minimo</code></td><td>No</td><td>Stock mínimo para las alertas. Por defecto 0.</td></tr>
                        <tr><td><code>categoria</code></td><td>No</td><td>Nombre de la categoría. Se crea si no existe.</td></tr>
                        <tr><td><code>codigo_barras</code></td><td>No</td><td>Código de barras (EAN-13).</td></tr>
                        <tr><td><code>unidad_medida</code></td><td>No</td><td>NIU, ZZ, KG, GR, L, ML, UND, CJA, PAQ, BOLSA, DOC, BOT, GL. Por defecto NIU.</td></tr>
                        <tr><td><code>marca</code></td><td>No</td><td>Marca del producto.</td></tr>
                        <tr><td><code>tipo_igv</code></td><td>No</td><td>1 = gravado, 8 = exonerado, 9 = inafecto. Por defecto 1.</td></tr>
                        <tr><td><code>codigo_producto_sunat</code></td><td>No</td><td>Código SUNAT de 8 dígitos (se usa al emitir comprobantes).</td></tr>
                        <tr><td><code>descripcion</code></td><td>No</td><td>Descripción del producto.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

    </section>
</div>
