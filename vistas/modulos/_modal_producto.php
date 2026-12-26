<!--=====================================
MODAL COMPARTIDO: NUEVO PRODUCTO
Se usa desde el POS y desde Nueva compra.
=======================================-->
<div id="modalProductoPOS" class="modal fade" role="dialog" style="z-index:1060">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
                <h4 class="modal-title"><i class="fa fa-plus"></i> Nuevo producto</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="nuevoProductoNombre">Nombre del producto *</label>
                    <input type="text" class="form-control" id="nuevoProductoNombre"
                        maxlength="150" autocomplete="off">
                </div>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nuevoProductoBarras">Código de barras</label>
                            <input type="text" class="form-control" id="nuevoProductoBarras"
                                maxlength="20" autocomplete="off" placeholder="Para escanear (opcional)">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nuevoProductoCategoria">Categoría</label>
                            <select class="form-control" id="nuevoProductoCategoria">
                                <option value="0">Sin categoría</option>
                                <?php foreach ($categoriasProducto as $categoria): ?>
                                <option value="<?= (int)$categoria["id"] ?>"><?= h($categoria["nombre"]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nuevoProductoPrecio">Precio de venta (S/, con IGV) *</label>
                            <input type="number" class="form-control" id="nuevoProductoPrecio"
                                min="0.01" step="0.01" value="">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nuevoProductoPrecioCompra">Precio de compra (S/)</label>
                            <input type="number" class="form-control" id="nuevoProductoPrecioCompra"
                                min="0" step="0.01" value="0">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nuevoProductoUnidad">Unidad de medida</label>
                            <select class="form-control" id="nuevoProductoUnidad">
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
                                <option value="UND">UND - Unidad (varía)</option>
                                <option value="GL">GL - Galón</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nuevoProductoStock">Stock inicial</label>
                            <input type="number" class="form-control" id="nuevoProductoStock"
                                min="0" step="0.001" value="0">
                        </div>
                    </div>
                </div>

                <!-- PRESENTACIONES (opcional): millar, paquete, etc.
                     Si se dejan vacias, el producto se vende solo en unidad base. -->
                <div class="form-group" style="margin-bottom:8px">
                    <button type="button" class="btn btn-xs btn-default" id="btnTogglePresRAP"
                        aria-expanded="false">
                        <i class="fa fa-cubes"></i> Presentaciones (opcional)
                        <i class="fa fa-caret-down"></i>
                    </button>
                    <p class="help-block" style="margin:6px 0 0">
                        Si el producto se vende en varias presentaciones. Precios con IGV.
                    </p>
                </div>
                <div id="areaPresRAP" style="display:none">
                    <table class="table table-bordered table-condensed" id="tablaPresRAP"
                        style="margin-bottom:6px">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th style="width:90px">Unid. base</th>
                                <th style="width:140px">Unidad NubeFact</th>
                                <th style="width:110px">Precio con IGV</th>
                                <th style="width:40px"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                    <button type="button" class="btn btn-xs btn-default" id="btnAddPresRAP">
                        <i class="fa fa-plus"></i> Agregar presentación
                    </button>
                </div>

                <div class="form-group" style="margin-top:10px">
                    <label for="nuevoProductoImagen">Imagen (opcional)</label>
                    <input type="file" id="nuevoProductoImagen" accept="image/*">
                    <p class="help-block">Las fotos grandes se optimizan automáticamente (máx. 1080 px y 2 MB).</p>
                    <img id="nuevoProductoImagenPreview" alt="Vista previa"
                        style="display:none;max-height:120px;max-width:100%;margin-top:8px;border-radius:4px">
                </div>
                <p class="text-danger" id="nuevoProductoError"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default pull-left" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success" id="btnGuardarProductoPOS">
                    <i class="fa fa-check"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>
