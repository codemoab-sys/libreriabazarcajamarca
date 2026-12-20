<?php
$datos = ControladorConfiguracion::ctrObtener();
$gruposDatos = $datos["grupos"];
$series = $datos["series"];
$puedeEditar = tiene_acceso(["SuperAdministrador"]);

$catalogo = [
    "EMPRESA" => [
        "titulo" => "Datos de la empresa",
        "descripcion" => "Información que aparece en tickets y comprobantes.",
        "icono" => "fa-building",
        "clase" => "col-md-6",
        "campos" => [
            "empresa_razon_social" => ["label" => "Razón social", "tipo" => "text", "ayuda" => "Ej. LIBRERIA BAZAR CAJAMARCA E.I.R.L."],
            "empresa_ruc" => ["label" => "RUC", "tipo" => "text", "ayuda" => "11 dígitos. Requerido para emitir facturas."],
            "empresa_domicilio_fiscal" => ["label" => "Domicilio fiscal", "tipo" => "text"],
            "empresa_telefono" => ["label" => "Teléfono", "tipo" => "text"],
            "empresa_email" => ["label" => "Correo de contacto", "tipo" => "email"],
        ],
    ],
    "TRIBUTOS" => [
        "titulo" => "Parámetros tributarios",
        "descripcion" => "Los precios de venta se ingresan con IGV incluido.",
        "icono" => "fa-percent",
        "clase" => "col-md-6",
        "campos" => [
            "porcentaje_igv" => ["label" => "IGV (%)", "tipo" => "number", "ayuda" => "Porcentaje usado para desglosar el IGV de cada venta."],
        ],
    ],
    "NUBEFACT" => [
        "titulo" => "Facturación electrónica (NubeFact)",
        "descripcion" => "NubeFact es la OSE autorizada por SUNAT: se le envía un JSON y devuelve el PDF/XML/CDR. Configura la ruta (URL), el token y el tipo de operación.",
        "icono" => "fa-cloud",
        "clase" => "col-md-6",
        "campos" => [
            "nubefact_entorno" => ["label" => "Entorno", "tipo" => "select",
                "opciones" => ["DEMO" => "DEMO (pruebas)", "PRODUCCION" => "PRODUCCIÓN"]],
            "nubefact_sunat_transaction" => ["label" => "Tipo de operación SUNAT", "tipo" => "select",
                "ayuda" => "sunat_transaction del JSON: 1 = venta interna (por defecto).",
                "opciones" => [
                    "1" => "1 - Venta interna",
                    "2" => "2 - Exportación",
                    "4" => "4 - Venta interna con anticipos",
                    "29" => "29 - Ventas no domiciliados",
                    "30" => "30 - Operación sujeta a detracción",
                    "31" => "31 - Detracción recursos hidrobiológicos",
                    "32" => "32 - Detracción transporte de pasajeros",
                    "33" => "33 - Detracción transporte de carga",
                    "34" => "34 - Operación sujeta a percepción",
                    "35" => "35 - Venta a turistas (Tax Free)",
                ]],
            "nubefact_ruta" => ["label" => "Ruta del API", "tipo" => "url",
                "ayuda" => "URL única de la cuenta, p. ej. https://doc.nubefact.com/api/v1/xxxx"],
            "nubefact_token" => ["label" => "Token de seguridad", "tipo" => "password",
                "ayuda" => "Dejar vacío para conservar el token actual."],
            "nubefact_enviar_cliente" => ["label" => "Enviar correo al cliente", "tipo" => "select",
                "opciones" => ["1" => "Sí", "0" => "No"]],
            "nubefact_enviar_sunat" => ["label" => "Enviar a SUNAT automáticamente", "tipo" => "select",
                "opciones" => ["1" => "Sí", "0" => "No"]],
            "formato_pdf_nubefact" => ["label" => "Formato del PDF", "tipo" => "select",
                "opciones" => ["TICKET" => "TICKET (80 mm)", "A5" => "A5", "A4" => "A4"]],
        ],
    ],
    "CONSULTAS" => [
        "titulo" => "Consulta de DNI / RUC (apis.net.pe)",
        "descripcion" => "Autocompleta nombre y dirección en clientes y proveedores.",
        "icono" => "fa-search",
        "clase" => "col-md-6",
        "campos" => [
            "apis_net_pe_token" => ["label" => "Token de apis.net.pe", "tipo" => "password",
                "ayuda" => "Dejar vacío para conservar el token actual."],
        ],
    ],
    "POS" => [
        "titulo" => "Punto de venta",
        "descripcion" => "Permisos para ajustar el precio de venta en el mostrador.",
        "icono" => "fa-shopping-cart",
        "clase" => "col-md-6",
        "campos" => [
            "pos_precio_editar_roles" => ["label" => "Perfiles que pueden editar el precio", "tipo" => "text",
                "ayuda" => "Separados por coma. Ej. SuperAdministrador,Administrador. "
                    . "El precio base siempre es el del catálogo."],
            "pos_precio_minimo_costo" => ["label" => "El precio no puede bajar del costo", "tipo" => "select",
                "opciones" => ["1" => "Sí, no se permite vender por debajo del costo", "0" => "No, se permite"]],
        ],
    ],
];

$render = function ($grupo, $clave, $campo) use ($gruposDatos, $puedeEditar) {
    if (!isset($gruposDatos[$grupo][$clave])) {
        return "";
    }
    $dato = $gruposDatos[$grupo][$clave];
    if (!$dato["editable"]) {
        return "";
    }

    $valor = (string)$dato["valor"];
    $tipo = $campo["tipo"];
    $esSecreto = !empty($dato["es_secreto"]) || $tipo === "password";
    $configurado = !empty($dato["configurado"]);
    $disabled = $puedeEditar ? "" : " disabled";
    $id = "cfg_" . $clave;

    $atributos = 'id="' . $id . '" name="datos[' . $clave . ']" class="form-control"';

    if ($esSecreto && $tipo === "password") {
        $atributos .= ' type="password" autocomplete="new-password" placeholder="'
            . ($configurado ? "Configurado; dejar vacío para conservarlo" : "Sin configurar") . '"';
    } elseif ($esSecreto) {
        $atributos .= ' type="' . h($tipo) . '" placeholder="'
            . ($configurado ? "Configurada; dejar vacío para conservarla" : "Sin configurar") . '"';
    } elseif ($tipo === "select") {
        $atributos .= "";
    } elseif ($tipo === "number") {
        $atributos .= ' type="number" step="0.01" min="0" max="100"';
    } else {
        $atributos .= ' type="' . h($tipo) . '"';
    }
    $atributos .= $disabled;

    $html = '<div class="form-group">';
    $html .= '<label for="' . $id . '">' . h($campo["label"]);
    if ($esSecreto) {
        $html .= ' <i class="fa fa-lock text-muted" title="Valor protegido"></i>';
    }
    $html .= '</label>';

    if ($tipo === "select") {
        $html .= '<select id="' . $id . '" name="datos[' . $clave . ']" class="form-control"' . $disabled . '>';
        foreach ($campo["opciones"] as $opValor => $opTexto) {
            $seleccionado = strtoupper($valor) === strtoupper((string)$opValor) ? " selected" : "";
            $html .= '<option value="' . h($opValor) . '"' . $seleccionado . '>' . h($opTexto) . '</option>';
        }
        $html .= '</select>';
    } else {
        $html .= '<input ' . $atributos . ' value="' . h($esSecreto ? "" : $valor) . '">';
    }

    if (!empty($campo["ayuda"])) {
        $html .= '<span class="help-block">' . h($campo["ayuda"]) . '</span>';
    }
    $html .= '</div>';
    return $html;
};
?>

<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <section class="content-header">
        <h1>
            Configuración
            <small>Empresa, tributos y facturación electrónica</small>
        </h1>
        <ol class="breadcrumb">
            <li><a href="principal"><i class="fa fa-dashboard"></i> Inicio</a></li>
            <li class="active">Configuración</li>
        </ol>
    </section>

    <section class="content">

        <?php if (!$puedeEditar): ?>
        <div class="callout callout-warning">
            <h4>Solo lectura</h4>
            <p>Solo el SuperAdministrador puede modificar la configuración del sistema.</p>
        </div>
        <?php endif; ?>

        <?php if (strtoupper((string)($gruposDatos["NUBEFACT"]["nubefact_entorno"]["valor"] ?? "DEMO")) === "DEMO"): ?>
        <div class="callout callout-info">
            <h4>Entorno NubeFact: DEMO</h4>
            <p>Los comprobantes se generan en la cuenta de prueba. Cambia a <strong>PRODUCCIÓN</strong> cuando coloques la ruta y el token reales.</p>
        </div>
        <?php endif; ?>

        <div class="row">
            <?php foreach ($catalogo as $grupo => $seccion): ?>
            <div class="<?= $seccion["clase"] ?>">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><i class="fa <?= $seccion["icono"] ?>"></i> <?= h($seccion["titulo"]) ?></h3>
                    </div>
                    <form class="formConfiguracion" data-grupo="<?= $grupo ?>">
                        <?= campoCSRF() ?>
                        <div class="box-body">
                            <p class="text-muted"><?= h($seccion["descripcion"]) ?></p>
                            <?php foreach ($seccion["campos"] as $clave => $campo) {
                                echo $render($grupo, $clave, $campo);
                            } ?>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary" <?= $puedeEditar ? '' : 'disabled' ?>>
                                <i class="fa fa-save"></i> Guardar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="box box-primary">
                    <div class="box-header with-border">
                        <h3 class="box-title"><i class="fa fa-picture-o"></i> Logo y favicon</h3>
                    </div>
                    <div class="box-body">
                        <p class="text-muted">Personaliza el logo del menú y el icono que aparece en la pestaña del navegador.</p>
                        <div class="row">
                            <?php
                            $imagenesMarca = [
                                "logo" => [
                                    "titulo" => "Logo de la empresa",
                                    "ayuda" => "PNG, JPG o WebP. Máximo 3 MB.",
                                    "acepta" => "image/png,image/jpeg,image/webp",
                                    "estilo" => "max-width:220px;max-height:90px",
                                ],
                                "favicon" => [
                                    "titulo" => "Favicon",
                                    "ayuda" => "PNG o ICO, máximo 512 x 512 px y 1 MB.",
                                    "acepta" => "image/png,image/x-icon",
                                    "estilo" => "width:48px;height:48px;object-fit:contain",
                                ],
                            ];
                            foreach ($imagenesMarca as $tipoMarca => $imagenMarca):
                                $rutaMarca = ControladorConfiguracion::ctrRutaImagenMarca($tipoMarca);
                            ?>
                            <div class="col-md-6">
                                <form class="formMarca" enctype="multipart/form-data">
                                    <?= campoCSRF() ?>
                                    <input type="hidden" name="tipo" value="<?= h($tipoMarca) ?>">
                                    <div class="form-group">
                                        <label><?= h($imagenMarca["titulo"]) ?></label>
                                        <div style="min-height:96px;margin-bottom:10px">
                                            <?php if ($rutaMarca !== ""): ?>
                                            <img src="<?= versionarRecurso($rutaMarca) ?>"
                                                alt="<?= h($imagenMarca["titulo"]) ?>" style="<?= h($imagenMarca["estilo"]) ?>">
                                            <?php else: ?>
                                            <span class="text-muted">No hay imagen personalizada.</span>
                                            <?php endif; ?>
                                        </div>
                                        <input type="file" name="archivo" accept="<?= h($imagenMarca["acepta"]) ?>"
                                            <?= $puedeEditar ? 'required' : 'disabled' ?>>
                                        <span class="help-block"><?= h($imagenMarca["ayuda"]) ?></span>
                                    </div>
                                    <button type="submit" class="btn btn-primary" <?= $puedeEditar ? '' : 'disabled' ?>>
                                        <i class="fa fa-upload"></i> Subir <?= h($tipoMarca) ?>
                                    </button>
                                </form>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!--=====================================
        SERIES Y CORRELATIVOS
        ======================================-->
        <div class="row">
            <div class="col-md-6">
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h3 class="box-title"><i class="fa fa-sort-numeric-asc"></i> Series y correlativos</h3>
                    </div>
                    <form id="formSeries">
                        <?= campoCSRF() ?>
                        <div class="box-body">
                            <p class="text-muted">Series con las que se emiten los comprobantes ante la OSE. Deben empezar con F (facturas), B (boletas) y T (tickets).</p>
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th style="width:110px">Tipo</th>
                                        <th>Serie</th>
                                        <th>Último número</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$series): ?>
                                    <tr><td colspan="3" class="text-center text-muted">No hay series registradas.</td></tr>
                                    <?php else: foreach ($series as $fila): ?>
                                    <tr>
                                        <td><?= h($fila["tipo"]) ?></td>
                                        <td><input type="text" class="form-control input-sm"
                                            name="series[<?= h($fila["tipo"]) ?>][serie]"
                                            value="<?= h($fila["serie"]) ?>" maxlength="4"
                                            <?= $puedeEditar ? '' : 'disabled' ?>></td>
                                        <td><input type="number" class="form-control input-sm"
                                            name="series[<?= h($fila["tipo"]) ?>][ultimo_numero]"
                                            value="<?= (int)$fila["ultimo_numero"] ?>" min="0" max="99999999"
                                            <?= $puedeEditar ? '' : 'disabled' ?>></td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                            <p class="help-block">El correlativo se incrementa solo al emitir. No se puede bajar si ya hay comprobantes emitidos con esa serie.</p>
                            <p class="text-danger" id="errorSeries"></p>
                        </div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary" <?= $puedeEditar ? '' : 'disabled' ?>>
                                <i class="fa fa-save"></i> Guardar series
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </section>
</div>
