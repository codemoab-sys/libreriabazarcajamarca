<div class="content-wrapper">
    <section class="content-header">
        <h1>Historial de ventas <small>Boletas, facturas y notas de venta</small></h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Historial de ventas</li>
        </ol>
    </section>

    <section class="content">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title">Buscar ventas</h3>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-md-3 col-sm-6">
                        <label for="buscarHistorialVentas">Código o cliente</label>
                        <input type="text" class="form-control" id="buscarHistorialVentas"
                            placeholder="Buscar por código o cliente">
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label for="tipoHistorialVentas">Documento</label>
                        <select class="form-control" id="tipoHistorialVentas">
                            <option value="">Todos</option>
                            <option value="BOLETA">Boletas</option>
                            <option value="FACTURA">Facturas</option>
                            <option value="NOTA">Notas de venta</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label for="estadoHistorialVentas">Estado de venta</label>
                        <select class="form-control" id="estadoHistorialVentas">
                            <option value="">Todos</option>
                            <option value="CONFIRMADA">Confirmadas</option>
                            <option value="ANULADA">Anuladas</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label for="desdeHistorialVentas">Desde</label>
                        <input type="date" class="form-control" id="desdeHistorialVentas">
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <label for="hastaHistorialVentas">Hasta</label>
                        <input type="date" class="form-control" id="hastaHistorialVentas">
                    </div>
                    <div class="col-md-1 col-sm-12">
                        <label>&nbsp;</label>
                        <div>
                            <button type="button" class="btn btn-success" id="filtrarHistorialVentas"
                                title="Buscar"><i class="fa fa-search"></i></button>
                            <button type="button" class="btn btn-default" id="limpiarHistorialVentas"
                                title="Limpiar"><i class="fa fa-eraser"></i></button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="box-body table-responsive">
                <table class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>Venta</th>
                            <th>Documento</th>
                            <th>Fecha</th>
                            <th>Cliente</th>
                            <th>Pagos</th>
                            <th class="text-center">Ítems</th>
                            <th class="text-right">Total</th>
                            <th>Estado</th>
                            <th>Cajero</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="tablaHistorialVentas">
                        <tr><td colspan="10" class="text-center text-muted">Cargando ventas...</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="box-footer">
                <div class="row">
                    <div class="col-sm-6"><span class="text-muted" id="infoHistorialVentas"></span></div>
                    <div class="col-sm-6 text-right">
                        <ul class="pagination pagination-sm no-margin" id="paginasHistorialVentas"></ul>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
