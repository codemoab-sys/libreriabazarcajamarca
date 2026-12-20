<?php

require_once __DIR__ . "/../modelo/configuracion.modelo.php";
require_once __DIR__ . "/../modelo/series.modelo.php";

/*=============================================
CONTROLADOR DE CONFIGURACION
=============================================*/

class ControladorConfiguracion
{
    const GRUPOS = ["EMPRESA", "TRIBUTOS", "NUBEFACT", "POS", "CONSULTAS"];
    const SECRETOS = ["nubefact_ruta", "nubefact_token", "apis_net_pe_token"];

    /*---------------------------------------------
    TODA LA CONFIGURACION (enmascarada)
    ---------------------------------------------*/
    static public function ctrObtener()
    {
        $campos = ModeloConfiguracion::mdlTodos(true);
        $grupos = [];

        foreach (self::GRUPOS as $grupo) {
            $grupos[$grupo] = [];
        }

        foreach ($campos as $clave => $campo) {
            $grupo = $campo["grupo"];
            if (!isset($grupos[$grupo])) {
                $grupos[$grupo] = [];
            }
            $esSecreto = in_array($clave, self::SECRETOS, true);
            $grupos[$grupo][$clave] = [
                "valor" => $esSecreto ? "" : $campo["valor"],
                "tipo" => $campo["tipo"],
                "editable" => (int)$campo["editable"],
                "es_secreto" => $esSecreto,
                "configurado" => $esSecreto && $campo["valor"] !== "",
            ];
        }

        return [
            "grupos" => $grupos,
            "series" => self::ctrSeries(),
        ];
    }

    /*---------------------------------------------
    SERIES Y CORRELATIVOS (solo lectura)
    ---------------------------------------------*/
    static public function ctrSeries()
    {
        $stmt = Conexion::conectar()->query(
            "SELECT tipo, serie, ultimo_numero FROM series ORDER BY id ASC"
        );
        return $stmt->fetchAll() ?: [];
    }

    /*---------------------------------------------
    GUARDAR UN GRUPO
    ---------------------------------------------*/
    static public function ctrGuardar($grupo, $datos)
    {
        $grupo = strtoupper(trim((string)$grupo));

        if (!in_array($grupo, self::GRUPOS, true)) {
            return ["ok" => false, "msg" => "Grupo de configuracion no valido."];
        }

        if (!is_array($datos) || !count($datos)) {
            return ["ok" => false, "msg" => "No se recibio ningun valor.",
                    "errores" => ["formulario" => "Formulario vacio."]];
        }

        $errores = [];
        $limpios = [];

        foreach ($datos as $clave => $valor) {
            $clave = (string)$clave;
            $valor = is_scalar($valor) ? trim((string)$valor) : "";

            switch ($clave) {

                case "empresa_razon_social":
                    if ($valor !== "" && mb_strlen($valor) < 3) {
                        $errores[$clave] = "La razon social es demasiado corta.";
                        continue 2;
                    }
                    $limpios[$clave] = mb_substr($valor, 0, 120);
                    break;

                case "empresa_ruc":
                    if ($valor !== "" && !preg_match('/^[0-9]{11}$/', $valor)) {
                        $errores[$clave] = "El RUC debe tener 11 digitos.";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "empresa_domicilio_fiscal":
                    $limpios[$clave] = mb_substr($valor, 0, 150);
                    break;

                case "empresa_telefono":
                    if ($valor !== "" && !preg_match('/^[0-9 +()-]{6,20}$/', $valor)) {
                        $errores[$clave] = "Telefono no valido.";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "empresa_email":
                    if ($valor !== "" && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                        $errores[$clave] = "Correo electronico no valido.";
                        continue 2;
                    }
                    $limpios[$clave] = mb_substr($valor, 0, 100);
                    break;

                case "porcentaje_igv":
                    if ($valor === "" || !is_numeric($valor)) {
                        $errores[$clave] = "Indica un porcentaje valido.";
                        continue 2;
                    }
                    $porcentaje = (float)$valor;
                    if ($porcentaje < 0 || $porcentaje > 100) {
                        $errores[$clave] = "El porcentaje debe estar entre 0 y 100.";
                        continue 2;
                    }
                    $limpios[$clave] = number_format($porcentaje, 2, '.', '');
                    break;

                case "nubefact_entorno":
                    $valor = strtoupper($valor);
                    if (!in_array($valor, ["DEMO", "PRODUCCION"], true)) {
                        $errores[$clave] = "Entorno no valido (demo o produccion).";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "nubefact_ruta":
                    if ($valor === "") {
                        continue 2;
                    }
                    if (!filter_var($valor, FILTER_VALIDATE_URL)
                        || strtolower((string)parse_url($valor, PHP_URL_SCHEME)) !== "https") {
                        $errores[$clave] = "La ruta de NubeFact debe ser una URL HTTPS válida.";
                        continue 2;
                    }
                    $limpios[$clave] = rtrim($valor, "/");
                    break;

                case "nubefact_token":
                case "apis_net_pe_token":
                    /* Secreto: vacio = conservar el actual */
                    if ($valor === "" || strpos($valor, "****") !== false) {
                        continue 2;
                    }
                    if (mb_strlen($valor) < 5) {
                        $errores[$clave] = "El token es demasiado corto.";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "nubefact_enviar_cliente":
                case "nubefact_enviar_sunat":
                    if (!in_array($valor, ["0", "1"], true)) {
                        $errores[$clave] = "Selecciona si o no.";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "formato_pdf_nubefact":
                    $valor = strtoupper($valor);
                    if (!in_array($valor, ["TICKET", "A4", "A5"], true)) {
                        $errores[$clave] = "Formato de PDF no valido (TICKET, A4 o A5).";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "nubefact_sunat_transaction":
                    /* Tipo de operacion SUNAT (guia NubeFact): por defecto venta interna. */
                    $permitidos = ["1", "2", "4", "29", "30", "31", "32", "33", "34", "35"];
                    if (!in_array($valor, $permitidos, true)) {
                        $errores[$clave] = "Tipo de operacion SUNAT no valido.";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                case "pos_precio_editar_roles":
                    /* Lista de perfiles separada por coma; vacio = nadie puede */
                    $limpios[$clave] = mb_substr($valor, 0, 150);
                    break;

                case "pos_precio_minimo_costo":
                    if (!in_array($valor, ["0", "1"], true)) {
                        $errores[$clave] = "Selecciona si o no.";
                        continue 2;
                    }
                    $limpios[$clave] = $valor;
                    break;

                default:
                    /* Clave desconocida: se ignora (no se crean claves nuevas) */
                    break;
            }
        }

        if ($errores) {
            return ["ok" => false, "msg" => "Revisa los datos ingresados.", "errores" => $errores];
        }
        if (!count($limpios)) {
            return ["ok" => false, "msg" => "No hay valores para guardar.",
                    "errores" => ["formulario" => "No se recibio ningun valor editable."]];
        }

        $ok = ModeloConfiguracion::mdlGuardarGrupo($grupo, $limpios);
        if (!$ok) {
            return ["ok" => false, "msg" => "No se pudo guardar la configuracion."];
        }

        auditar("CONFIGURACION_GUARDAR", "configuracion", null, [
            "grupo" => $grupo,
            "claves" => array_keys($limpios),
        ]);

        return [
            "ok" => true,
            "msg" => "Configuracion guardada correctamente.",
            "grupos" => self::ctrObtener()["grupos"],
        ];
    }

    /*---------------------------------------------
    GUARDAR SERIES Y CORRELATIVOS
    ---------------------------------------------*/
    static public function ctrGuardarSeries($datos)
    {
        if (!is_array($datos) || !count($datos)) {
            return ["ok" => false, "msg" => "No se recibieron series."];
        }

        /* Prefijos exigidos por la guia de NubeFact: F para facturas y sus
           notas, B para boletas y sus notas, T para el ticket interno. */
        $prefijos = [
            "FACTURA" => "F",
            "BOLETA" => "B",
            "TICKET" => "T",
            "NOTA_CREDITO_FACTURA" => "F",
            "NOTA_DEBITO_FACTURA" => "F",
            "NOTA_CREDITO_BOLETA" => "B",
            "NOTA_DEBITO_BOLETA" => "B",
        ];
        $tiposNube = [
            "FACTURA" => 1, "BOLETA" => 2, "TICKET" => 0,
            "NOTA_CREDITO_FACTURA" => 3, "NOTA_CREDITO_BOLETA" => 3,
            "NOTA_DEBITO_FACTURA" => 4, "NOTA_DEBITO_BOLETA" => 4,
        ];
        $db = Conexion::conectar();
        $limpios = [];

        foreach ($datos as $tipo => $fila) {
            $tipo = strtoupper(trim((string)$tipo));
            if (!isset($prefijos[$tipo]) || !is_array($fila)) continue;

            $serie = strtoupper(trim((string)($fila["serie"] ?? "")));
            if (!preg_match('/^[A-Z0-9]{4}$/', $serie)) {
                return ["ok" => false, "msg" => "La serie de $tipo debe tener 4 caracteres."];
            }
            if ($serie[0] !== $prefijos[$tipo]) {
                return ["ok" => false, "msg" => "La serie de $tipo debe empezar con " . $prefijos[$tipo] . "."];
            }

            $numero = (int)($fila["ultimo_numero"] ?? -1);
            if ($numero < 0 || $numero > 99999999) {
                return ["ok" => false, "msg" => "El correlativo de $tipo no es valido."];
            }

            $actual = $db->prepare("SELECT ultimo_numero FROM series WHERE tipo = :tipo LIMIT 1");
            $actual->execute([":tipo" => $tipo]);
            $ultimoActual = (int)$actual->fetchColumn();

            $emitidos = $db->prepare(
                "SELECT COUNT(*) FROM comprobantes_electronicos
                 WHERE tipo_de_comprobante = :tipo AND serie = :serie"
            );
            $emitidos->execute([":tipo" => $tiposNube[$tipo], ":serie" => $serie]);
            if ((int)$emitidos->fetchColumn() > 0 && $numero < $ultimoActual) {
                return ["ok" => false, "msg" => "No se puede bajar el correlativo de $tipo: ya hay comprobantes emitidos."];
            }

            $limpios[] = ["tipo" => $tipo, "serie" => $serie, "numero" => $numero];
        }

        if (!$limpios) {
            return ["ok" => false, "msg" => "No se recibieron series validas."];
        }
        if (!ModeloSeries::mdlActualizarSeries($limpios)) {
            return ["ok" => false, "msg" => "No se pudieron guardar las series."];
        }

        auditar("SERIES_ACTUALIZAR", "series", null, ["tipos" => array_column($limpios, "tipo")]);
        return ["ok" => true, "msg" => "Series actualizadas correctamente.", "series" => self::ctrSeries()];
    }

    static public function ctrRutaImagenMarca($tipo)
    {
        $extensiones = [
            "logo" => ["png", "jpg", "webp"],
            "favicon" => ["png", "ico"],
        ];
        if (!isset($extensiones[$tipo])) {
            return "";
        }

        foreach ($extensiones[$tipo] as $extension) {
            $archivo = $tipo . "." . $extension;
            if (is_file(__DIR__ . "/../vistas/img/empresa/" . $archivo)) {
                return "vistas/img/empresa/" . $archivo;
            }
        }

        return "";
    }

    static public function ctrSubirImagenMarca($tipo, $archivo)
    {
        $mimes = [
            "logo" => [
                "image/png" => "png",
                "image/jpeg" => "jpg",
                "image/webp" => "webp",
            ],
            "favicon" => [
                "image/png" => "png",
                "image/x-icon" => "ico",
                "image/vnd.microsoft.icon" => "ico",
            ],
        ];

        if (!isset($mimes[$tipo])) {
            return ["ok" => false, "msg" => "Tipo de imagen no valido."];
        }
        if (!is_array($archivo) || !isset($archivo["error"])) {
            return ["ok" => false, "msg" => "No se recibio una imagen valida."];
        }
        if ($archivo["error"] === UPLOAD_ERR_INI_SIZE || $archivo["error"] === UPLOAD_ERR_FORM_SIZE) {
            return ["ok" => false, "msg" => "La imagen supera el tamaño maximo permitido."];
        }
        if ($archivo["error"] !== UPLOAD_ERR_OK || !isset($archivo["tmp_name"])
            || !is_uploaded_file($archivo["tmp_name"])) {
            return ["ok" => false, "msg" => "No se recibio una imagen valida."];
        }

        $limiteBytes = $tipo === "logo" ? 3 * 1024 * 1024 : 1024 * 1024;
        if ((int)($archivo["size"] ?? 0) <= 0 || (int)$archivo["size"] > $limiteBytes) {
            return [
                "ok" => false,
                "msg" => $tipo === "logo"
                    ? "El logo debe pesar como maximo 3 MB."
                    : "El favicon debe pesar como maximo 1 MB.",
            ];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($archivo["tmp_name"]);
        if (!isset($mimes[$tipo][$mime])) {
            return ["ok" => false, "msg" => "Formato no permitido para esta imagen."];
        }

        $dimensiones = getimagesize($archivo["tmp_name"]);
        if ($dimensiones === false || $dimensiones[0] < 1 || $dimensiones[1] < 1
            || $dimensiones[0] > 5000 || $dimensiones[1] > 5000) {
            return ["ok" => false, "msg" => "La imagen tiene dimensiones no validas."];
        }
        if ($tipo === "favicon" && ($dimensiones[0] > 512 || $dimensiones[1] > 512)) {
            return ["ok" => false, "msg" => "El favicon no debe superar 512 x 512 pixeles."];
        }

        $directorio = __DIR__ . "/../vistas/img/empresa";
        if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
            return ["ok" => false, "msg" => "No se pudo preparar la carpeta de imágenes de la empresa."];
        }

        $extension = $mimes[$tipo][$mime];
        $destino = $directorio . "/" . $tipo . "." . $extension;
        if (!move_uploaded_file($archivo["tmp_name"], $destino)) {
            return ["ok" => false, "msg" => "No se pudo guardar la imagen."];
        }

        foreach (array_unique(array_values($mimes[$tipo])) as $extensionAnterior) {
            $anterior = $directorio . "/" . $tipo . "." . $extensionAnterior;
            if ($anterior !== $destino && is_file($anterior) && !unlink($anterior)) {
                error_log("No se pudo reemplazar imagen de marca anterior: " . $anterior);
            }
        }

        auditar("CONFIGURACION_IMAGEN_MARCA", "configuracion", null, [
            "tipo" => $tipo,
            "formato" => $extension,
        ]);

        return [
            "ok" => true,
            "ruta" => "vistas/img/empresa/" . $tipo . "." . $extension,
            "msg" => $tipo === "logo" ? "Logo actualizado correctamente." : "Favicon actualizado correctamente.",
        ];
    }
}
