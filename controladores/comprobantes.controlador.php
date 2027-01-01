<?php

require_once __DIR__ . "/../modelo/config.php";
require_once __DIR__ . "/../modelo/util.php";
require_once __DIR__ . "/../modelo/comprobantes.modelo.php";
require_once __DIR__ . "/../modelo/pos.modelo.php";
require_once __DIR__ . "/../modelo/clientes.modelo.php";
require_once __DIR__ . "/../modelo/nubefact.php";
require_once __DIR__ . "/../modelo/configuracion.modelo.php";

/*=============================================
CONTROLADOR DE COMPROBANTES ELECTRONICOS

Flujo de emision:
  1. Si la venta ya tiene comprobante, se VERIFICA el estado real en
     NubeFact (operacion 2) antes de cualquier reenvio.
  2. Solo si NubeFact no conoce el documento se reenvia, reutilizando el
     MISMO serie, numero y codigo_unico. Gracias a `codigo_unico`,
     NubeFact no genera un comprobante duplicado.
=============================================*/

class ControladorComprobantes
{
    const ROLES_EMISION = ["SuperAdministrador", "Administrador", "Caja", "Ventas"];
    const ROLES_ADMIN = ["SuperAdministrador", "Administrador"];

    /*---------------------------------------------
    LISTADO
    ---------------------------------------------*/
    static public function ctrListar($filtros = [])
    {
        return ModeloComprobantes::mdlListar($filtros);
    }

    static public function ctrVentasSinComprobante($filtros = [])
    {
        return ModeloComprobantes::mdlVentasSinComprobante($filtros);
    }

    static public function ctrObtener($id)
    {
        return ModeloComprobantes::mdlMostrar((int)$id);
    }

    /*---------------------------------------------
    CONFIG PARA NUBEFACT
    ---------------------------------------------*/
    static private function ctrConfigNubeFact()
    {
        return [
            "ruta" => ModeloConfiguracion::mdlObtener("nubefact_ruta", ""),
            "token" => ModeloConfiguracion::mdlValorSecuro("nubefact_token", ""),
            "entorno" => ModeloConfiguracion::mdlObtener("nubefact_entorno", "demo"),
            "enviar_sunat" => ModeloConfiguracion::mdlObtener("nubefact_enviar_sunat", "1") === "1",
            "enviar_cliente" => ModeloConfiguracion::mdlObtener("nubefact_enviar_cliente", "0") === "1",
            "formato_pdf" => ModeloConfiguracion::mdlObtener("formato_pdf_nubefact", "TICKET"),
            "sunat_transaction" => (int)ModeloConfiguracion::mdlObtener("nubefact_sunat_transaction", "1"),
            "porcentaje_igv" => ModeloConfiguracion::mdlObtener("porcentaje_igv", "18.00"),
            "codigo_unico" => null,
        ];
    }

    /*---------------------------------------------
    UTILIDADES DE RESPUESTA
    ---------------------------------------------*/

    /* Indica si la respuesta de NubeFact describe un comprobante existente. */
    static private function ctrRespuestaDescribeComprobante($respuesta)
    {
        if (!is_array($respuesta)) {
            return false;
        }
        if (isset($respuesta["serie"]) && (int)($respuesta["numero"] ?? 0) > 0) {
            return true;
        }
        if (array_key_exists("aceptada_por_sunat", $respuesta)) {
            return true;
        }
        if (!empty($respuesta["enlace"])) {
            return true;
        }
        return false;
    }

    /* Traduce la respuesta de NubeFact a los campos del comprobante. */
    static private function ctrCamposRespuesta($respuesta)
    {
        $aceptada = null;
        if (isset($respuesta["aceptada_por_sunat"])) {
            $aceptada = (int)$respuesta["aceptada_por_sunat"] ? 1 : 0;
        }
        return [
            "aceptada_por_sunat" => $aceptada,
            "enlace" => $respuesta["enlace"] ?? null,
            "enlace_del_pdf" => $respuesta["enlace_del_pdf"] ?? null,
            "enlace_del_xml" => $respuesta["enlace_del_xml"] ?? null,
            "enlace_del_cdr" => $respuesta["enlace_del_cdr"] ?? null,
            "sunat_responsecode" => $respuesta["sunat_responsecode"] ?? null,
            "sunat_description" => $respuesta["sunat_description"] ?? null,
            "sunat_note" => $respuesta["sunat_note"] ?? null,
            "sunat_soap_error" => $respuesta["sunat_soap_error"] ?? null,
            "anulado" => !empty($respuesta["anulado"]) ? 1 : 0,
            "cadena_para_codigo_qr" => $respuesta["cadena_para_codigo_qr"] ?? null,
            "codigo_hash" => $respuesta["codigo_hash"] ?? null,
            "sunat_ticket_numero" => $respuesta["sunat_ticket_numero"] ?? null,
        ];
    }

    static private function ctrEstadoRespuesta($campos)
    {
        if (!empty($campos["anulado"])) {
            return "ANULADA";
        }
        if ($campos["aceptada_por_sunat"] === 1) {
            return "EMITIDA";
        }

        $detalle = trim(
            (string)($campos["sunat_description"] ?? "") . " "
            . (string)($campos["sunat_note"] ?? "")
        );
        if ($detalle !== "" && preg_match('/\b(pendiente|en proceso|procesando|en cola)\b/i', $detalle)) {
            return "PENDIENTE";
        }
        if (trim((string)($campos["sunat_soap_error"] ?? "")) !== "") {
            return "ERROR";
        }

        $codigo = trim((string)($campos["sunat_responsecode"] ?? ""));
        if ($detalle !== "" || ($codigo !== "" && $codigo !== "0")) {
            return "RECHAZADA";
        }

        return "PENDIENTE";
    }

    /*---------------------------------------------
    EMITIR
    ---------------------------------------------*/
    static public function ctrEmitir($idVenta, $tipoSolicitado = null)
    {
        $venta = ModeloPOS::mdlObtenerVenta((int)$idVenta);
        if (!$venta) {
            return ["codigo" => 404, "msg" => "Venta no encontrada."];
        }
        if ($venta["estado"] !== "CONFIRMADA") {
            return ["codigo" => 422, "msg" => "Solo se pueden emitir comprobantes de ventas confirmadas."];
        }

        $tipoComprobante = strtoupper(trim((string)($venta["tipo_comprobante"] ?? "")));
        if (!in_array($tipoComprobante, ["FACTURA", "BOLETA"], true)) {
            return ["codigo" => 422, "msg" => "Las notas de venta son internas y no se envian a NubeFact ni a SUNAT."];
        }
        $tipoSolicitado = strtoupper(trim((string)$tipoSolicitado));
        if ($tipoSolicitado !== "" && $tipoSolicitado !== "AUTO" && $tipoSolicitado !== $tipoComprobante) {
            return ["codigo" => 422, "msg" => "El tipo solicitado no coincide con el documento seleccionado para esta venta."];
        }

        $existente = ModeloComprobantes::mdlMostrarPorVenta((int)$idVenta);

        /* --- Ya existe un comprobante: se decide segun su estado --- */
        if ($existente) {
            if ($existente["estado"] === "EMITIDA") {
                return ["codigo" => 409, "msg" => "Esta venta ya tiene un comprobante emitido.",
                        "id" => (int)$existente["id"], "estado" => $existente["estado"],
                        "enlace" => $existente["enlace"] ?? null,
                        "pdf" => $existente["enlace_del_pdf"] ?? null,
                        "xml" => $existente["enlace_del_xml"] ?? null,
                        "cdr" => $existente["enlace_del_cdr"] ?? null];
            }
            if ($existente["estado"] === "ANULADA") {
                return ["codigo" => 409, "msg" => "Esta venta tiene un comprobante anulado.",
                        "id" => (int)$existente["id"], "estado" => $existente["estado"]];
            }
        }

        $cliente = ModeloClientes::mdlObtener((int)$venta["id_cliente"]);
        if (!$cliente) {
            return ["codigo" => 404, "msg" => "Cliente no encontrado."];
        }

        /* Validacion de cliente para factura */
        if ($tipoComprobante === "FACTURA" && $cliente["tipo_documento"] !== "6") {
            return ["codigo" => 422, "msg" => "Para emitir factura el cliente debe tener RUC."];
        }
        if ($tipoComprobante === "FACTURA" && trim((string)($cliente["direccion"] ?? "")) === "") {
            return ["codigo" => 422, "msg" => "Para emitir factura el cliente debe tener dirección registrada."];
        }
        if ($cliente["tipo_documento"] === "-" || $cliente["numero_documento"] === "00000000") {
            /* cliente varios: solo boleta */
            $tipoComprobante = "BOLETA";
            if ((float)$venta["total"] >= 700) {
                return ["codigo" => 422, "msg" => "Las boletas de S/ 700 o mas requieren identificar al cliente con su documento (DNI u otro)."];
            }
        }

        $config = self::ctrConfigNubeFact();
        if (trim($config["ruta"]) === "" || trim($config["token"]) === "") {
            return ["codigo" => 422, "msg" => "Configura la ruta y el token de NubeFact en Configuracion."];
        }

        /* --- Re-emision de un comprobante no confirmado ---
           Primero se consulta el estado real en NubeFact. Si el documento
           ya existe alli, no se reenvia nada: solo se actualiza el estado
           local. Si no existe, se reenvia el MISMO payload (mismo serie,
           numero y codigo_unico), de modo que no se genere un duplicado. */
        if ($existente && in_array($existente["estado"], ModeloComprobantes::ESTADOS_RECUPERABLES, true)) {
            $verificacion = NubeFact::consultarComprobante($config["ruta"], $config["token"], $existente);

            if (!$verificacion["ok"]) {
                return [
                    "codigo" => 422,
                    "msg" => "No se pudo consultar el estado en NubeFact. No se reenvió el comprobante para evitar duplicarlo: "
                        . $verificacion["error"],
                    "id" => (int)$existente["id"],
                    "estado" => $existente["estado"],
                ];
            }

            if (self::ctrRespuestaDescribeComprobante($verificacion["respuesta"])) {
                $campos = self::ctrCamposRespuesta($verificacion["respuesta"]);
                $estado = self::ctrEstadoRespuesta($campos);
                $campos["estado"] = $estado;
                $campos["json_respuesta"] = $verificacion["raw"];
                ModeloComprobantes::mdlActualizarConsulta((int)$existente["id"], $campos);

                auditar("CONSULTAR_COMPROBANTE", "comprobantes_electronicos", (int)$existente["id"], [
                    "resultado" => $estado,
                    "origen" => "reemision",
                ]);

                $enlace = !empty($campos["enlace"]) ? $campos["enlace"] : ($existente["enlace"] ?? null);
                $pdf = !empty($campos["enlace_del_pdf"])
                    ? $campos["enlace_del_pdf"] : ($existente["enlace_del_pdf"] ?? null);
                $xml = !empty($campos["enlace_del_xml"])
                    ? $campos["enlace_del_xml"] : ($existente["enlace_del_xml"] ?? null);
                $cdr = !empty($campos["enlace_del_cdr"])
                    ? $campos["enlace_del_cdr"] : ($existente["enlace_del_cdr"] ?? null);
                $mensajeEstado = $estado === "PENDIENTE"
                    ? "NubeFact todavía indica que el comprobante está pendiente. No se reenvió."
                    : "El comprobante ya existía en NubeFact. Estado actualizado a " . $estado . ".";

                return [
                    "codigo" => 200,
                    "msg" => $mensajeEstado,
                    "id" => (int)$existente["id"],
                    "estado" => $estado,
                    "verificado" => true,
                    "enlace" => $enlace,
                    "pdf" => $pdf,
                    "xml" => $xml,
                    "cdr" => $cdr,
                ];
            }
        }

        /* --- Preparacion del payload --- */
        if ($existente && in_array($existente["estado"], ["ENVIANDO", "ERROR", "SIN_RESPUESTA", "PENDIENTE"], true)) {
            /* Se reutiliza el payload original: garantiza el mismo
               serie, numero y codigo_unico (idempotencia ante NubeFact). */
            $payload = null;
            if (!empty($existente["json_enviado"])) {
                $decodificado = json_decode((string)$existente["json_enviado"], true);
                if (is_array($decodificado) && isset($decodificado["operacion"])) {
                    $payload = $decodificado;
                }
            }

            $serie = $existente["serie"];
            $numero = (int)$existente["numero"];
            $idComprobante = (int)$existente["id"];
        } elseif ($existente && $existente["estado"] === "RECHAZADA") {
            /* El documento fue rechazado por SUNAT: nunca se emitio, por lo
               que se reintenta la misma venta con un correlativo nuevo sobre
               la misma fila (no se duplica el comprobante). */
            try {
                $serieNumero = ModeloSeries::mdlReservar($tipoComprobante);
            } catch (PDOException $e) {
                error_log("Comprobantes reservar correlativo para reintento: " . $e->getMessage());
                return ["codigo" => 500, "msg" => "No se pudo reservar el correlativo del comprobante."];
            } catch (Exception $e) {
                return ["codigo" => 500, "msg" => $e->getMessage()];
            }
            $serie = $serieNumero["serie"];
            $numero = (int)$serieNumero["numero"];
            $idComprobante = (int)$existente["id"];
            $payload = null;
            $config["codigo_unico"] = ($tipoComprobante === "FACTURA" ? "1" : "2") . $serie . $numero;
            ModeloComprobantes::mdlReasignarNumero($idComprobante, $serie, $numero, $config["codigo_unico"]);
        } else {
            /* Comprobante nuevo: se reserva el correlativo. */
            try {
                $serieNumero = ModeloSeries::mdlReservar($tipoComprobante);
            } catch (PDOException $e) {
                error_log("Comprobantes reservar correlativo: " . $e->getMessage());
                return ["codigo" => 500, "msg" => "No se pudo reservar el correlativo del comprobante."];
            } catch (Exception $e) {
                return ["codigo" => 500, "msg" => $e->getMessage()];
            }
            $serie = $serieNumero["serie"];
            $numero = (int)$serieNumero["numero"];
            $idComprobante = 0;
            $payload = null;
        }

        if ($payload === null) {
            $config["codigo_unico"] = ($tipoComprobante === "FACTURA" ? "1" : "2") . $serie . $numero;
            $payload = NubeFact::construirComprobante(
                $venta,
                $venta["detalle"],
                $cliente,
                $tipoComprobante,
                $serie,
                $numero,
                $config
            );
        }

        /* --- Registro local --- */
        if ($idComprobante === 0) {
            $idComprobante = ModeloComprobantes::mdlCrearPendiente([
                "id_venta" => (int)$idVenta,
                "tipo_de_comprobante" => $tipoComprobante === "FACTURA" ? 1 : 2,
                "serie" => $serie,
                "numero" => $numero,
                "codigo_unico" => $config["codigo_unico"] ?? (($tipoComprobante === "FACTURA" ? "1" : "2") . $serie . $numero),
                "cliente_tipo_de_documento" => $cliente["tipo_documento"],
                "cliente_numero_de_documento" => $cliente["numero_documento"],
                "cliente_denominacion" => $cliente["nombre"],
                "cliente_direccion" => $cliente["direccion"],
                "cliente_email" => $cliente["email"],
                "fecha_emision" => date("Y-m-d", strtotime($venta["fecha"])),
                "moneda" => 1,
                "subtotal" => (float)$venta["subtotal"],
                "total_igv" => (float)$venta["igv"],
                "total" => (float)$venta["total"],
                "id_usuario" => (int)($_SESSION["id"] ?? 0),
            ]);

            if (!$idComprobante) {
                return ["codigo" => 500, "msg" => "No se pudo registrar el comprobante."];
            }
        }

        /* --- Envio a NubeFact --- */
        $envio = NubeFact::enviar($config["ruta"], $config["token"], $payload);

        $respuesta = $envio["respuesta"];
        $estado = "RECHAZADA";
        $anulado = 0;
        $aceptada = null;
        $enlace = null;
        $pdf = null;
        $xml = null;
        $cdr = null;
        $rc = null;
        $desc = null;
        $note = null;
        $soap = null;
        $sunatTicket = null;
        $qr = null;
        $hash = null;

        if ($envio["ok"] && is_array($respuesta)) {
            $campos = self::ctrCamposRespuesta($respuesta);
            $aceptada = $campos["aceptada_por_sunat"];
            $estado = self::ctrEstadoRespuesta($campos);
            $anulado = $campos["anulado"];
            $enlace = $campos["enlace"];
            $pdf = $campos["enlace_del_pdf"];
            $xml = $campos["enlace_del_xml"];
            $cdr = $campos["enlace_del_cdr"];
            $rc = $campos["sunat_responsecode"];
            $desc = $campos["sunat_description"];
            $note = $campos["sunat_note"];
            $soap = $campos["sunat_soap_error"];
            $sunatTicket = $campos["sunat_ticket_numero"];
            $qr = $campos["cadena_para_codigo_qr"];
            $hash = $campos["codigo_hash"];
        } else {
            $estado = "ERROR";
            $desc = $envio["error"];
            if (is_array($respuesta)) {
                $campos = self::ctrCamposRespuesta($respuesta);
                $enlace = $campos["enlace"];
                $pdf = $campos["enlace_del_pdf"];
                $xml = $campos["enlace_del_xml"];
                $cdr = $campos["enlace_del_cdr"];
            }
            if ($envio["http"] === 0) {
                $estado = "SIN_RESPUESTA";
            }
        }

        ModeloComprobantes::mdlActualizarRespuesta($idComprobante, [
            "estado" => $estado,
            "json_enviado" => json_encode($payload, JSON_UNESCAPED_UNICODE),
            "json_respuesta" => $envio["raw"],
            "enlace" => $enlace,
            "enlace_del_pdf" => $pdf,
            "enlace_del_xml" => $xml,
            "enlace_del_cdr" => $cdr,
            "aceptada_por_sunat" => $aceptada,
            "sunat_responsecode" => $rc,
            "sunat_description" => $desc,
            "sunat_note" => $note,
            "sunat_soap_error" => $soap,
            "sunat_ticket_numero" => $sunatTicket,
            "anulado" => $anulado,
            "cadena_para_codigo_qr" => $qr,
            "codigo_hash" => $hash,
        ]);

        if ($estado === "EMITIDA") {
            auditar("EMITIR_COMPROBANTE", "comprobantes_electronicos", $idComprobante, [
                "serie" => $serie,
                "numero" => $numero,
                "entorno" => $config["entorno"],
            ]);
            return [
                "codigo" => 200,
                "msg" => "Comprobante emitido correctamente.",
                "id" => $idComprobante,
                "enlace" => $enlace,
                "pdf" => $pdf,
                "xml" => $xml,
                "cdr" => $cdr,
                "estado" => $estado,
            ];
        }

        auditar("EMITIR_COMPROBANTE_ERROR", "comprobantes_electronicos", $idComprobante, [
            "serie" => $serie,
            "numero" => $numero,
            "estado" => $estado,
        ]);

        $mensaje = $desc ?: ($soap ?: "No se pudo emitir el comprobante.");
        if ($estado === "PENDIENTE") {
            $mensaje = "NubeFact recibió el comprobante, pero SUNAT aún lo muestra pendiente. "
                . "Consulta el estado antes de volver a intentarlo.";
        } elseif ($estado === "SIN_RESPUESTA") {
            $mensaje = "No se pudo confirmar la emision (se perdio la conexion con NubeFact). "
                . "El comprobante quedo pendiente de verificacion: usa 'Consultar estado' "
                . "para confirmarlo antes de reintentar.";
        }

        return [
            "codigo" => 422,
            "msg" => $mensaje,
            "id" => $idComprobante,
            "estado" => $estado,
            "enlace" => $enlace,
            "pdf" => $pdf,
            "xml" => $xml,
            "cdr" => $cdr,
        ];
    }

    /*---------------------------------------------
    CONSULTAR ESTADO EN NUBEFACT (operacion 2)
    ---------------------------------------------*/
    static public function ctrConsultarEstado($id)
    {
        $comp = ModeloComprobantes::mdlMostrar((int)$id);
        if (!$comp) {
            return ["codigo" => 404, "msg" => "Comprobante no encontrado."];
        }
        if ($comp["anulado"] && $comp["estado"] === "ANULADA") {
            return ["codigo" => 422, "msg" => "El comprobante ya esta anulado."];
        }

        $config = self::ctrConfigNubeFact();
        if (trim($config["ruta"]) === "" || trim($config["token"]) === "") {
            return ["codigo" => 422, "msg" => "Configura la ruta y el token de NubeFact en Configuracion."];
        }

        $envio = NubeFact::consultarComprobante($config["ruta"], $config["token"], $comp);

        if (!$envio["ok"]) {
            auditar("CONSULTAR_COMPROBANTE_ERROR", "comprobantes_electronicos", (int)$id, $envio["error"]);
            return [
                "codigo" => 422,
                "msg" => "No se pudo consultar el comprobante en NubeFact: " . $envio["error"],
                "id" => (int)$id,
            ];
        }

        if (!self::ctrRespuestaDescribeComprobante($envio["respuesta"])) {
            auditar("CONSULTAR_COMPROBANTE", "comprobantes_electronicos", (int)$id, "NO_ENCONTRADO");
            return [
                "codigo" => 200,
                "msg" => "NubeFact no tiene registrado este comprobante. Puedes reemitirlo "
                    . "con el mismo numero (no se generara un duplicado).",
                "id" => (int)$id,
                "encontrado" => false,
            ];
        }

        $campos = self::ctrCamposRespuesta($envio["respuesta"]);
        $estado = self::ctrEstadoRespuesta($campos);
        $campos["estado"] = $estado;
        $campos["json_respuesta"] = $envio["raw"];

        ModeloComprobantes::mdlActualizarConsulta((int)$id, $campos);

        auditar("CONSULTAR_COMPROBANTE", "comprobantes_electronicos", (int)$id, $estado);

        return [
            "codigo" => 200,
            "msg" => "Estado actualizado: " . $estado . ".",
            "id" => (int)$id,
            "estado" => $estado,
            "encontrado" => true,
        ];
    }

    /*---------------------------------------------
    CONSULTAR LA COMUNICACION DE BAJA (operacion 4)
    ---------------------------------------------*/
    static public function ctrConsultarAnulacion($id)
    {
        $comp = ModeloComprobantes::mdlMostrar((int)$id);
        if (!$comp) {
            return ["codigo" => 404, "msg" => "Comprobante no encontrado."];
        }

        $config = self::ctrConfigNubeFact();
        if (trim($config["ruta"]) === "" || trim($config["token"]) === "") {
            return ["codigo" => 422, "msg" => "Configura la ruta y el token de NubeFact en Configuracion."];
        }

        $envio = NubeFact::consultarAnulacion($config["ruta"], $config["token"], $comp);

        if (!$envio["ok"]) {
            return [
                "codigo" => 422,
                "msg" => "No se pudo consultar la comunicacion de baja: " . $envio["error"],
                "id" => (int)$id,
            ];
        }

        $respuesta = $envio["respuesta"];
        $campos = self::ctrCamposRespuesta(is_array($respuesta) ? $respuesta : []);
        $aceptada = $campos["aceptada_por_sunat"];

        if (!self::ctrRespuestaDescribeComprobante($respuesta) && !isset($respuesta["sunat_ticket_numero"])) {
            return [
                "codigo" => 200,
                "msg" => "NubeFact todavia no registra la comunicacion de baja de este comprobante.",
                "id" => (int)$id,
                "encontrado" => false,
            ];
        }

        $estadoAnulacion = ($aceptada === 1) ? "ACEPTADA" : "PENDIENTE";
        $estado = ($estadoAnulacion === "ACEPTADA") ? "ANULADA" : $comp["estado"];

        ModeloComprobantes::mdlRegistrarAnulacion((int)$id, [
            "estado" => $estado,
            "anulado" => $estadoAnulacion === "ACEPTADA" ? 1 : 0,
            "motivo" => $comp["anulacion_motivo"],
            "anulacion_estado" => $estadoAnulacion,
            "json" => $envio["raw"],
            "sunat_ticket_numero" => $campos["sunat_ticket_numero"],
            "enlace" => $campos["enlace"],
            "enlace_del_pdf" => $campos["enlace_del_pdf"],
            "enlace_del_xml" => $campos["enlace_del_xml"],
            "enlace_del_cdr" => $campos["enlace_del_cdr"],
        ]);

        auditar("CONSULTAR_ANULACION_COMPROBANTE", "comprobantes_electronicos", (int)$id, $estadoAnulacion);

        return [
            "codigo" => 200,
            "msg" => "Comunicacion de baja: " . $estadoAnulacion . ".",
            "id" => (int)$id,
            "estado" => $estado,
            "anulacion_estado" => $estadoAnulacion,
            "encontrado" => true,
        ];
    }

    /*---------------------------------------------
    ANULAR (COMUNICACION DE BAJA)

    El comprobante solo queda ANULADA cuando NubeFact confirma la baja.
    Si la API falla, el estado queda PENDIENTE para poder verificarlo
    despues (operacion 4), sin marcar falsamente la anulacion.
    ---------------------------------------------*/
    static public function ctrAnular($id, $motivo)
    {
        $comp = ModeloComprobantes::mdlMostrar((int)$id);
        if (!$comp) {
            return ["codigo" => 404, "msg" => "Comprobante no encontrado."];
        }
        if ($comp["anulado"]) {
            return ["codigo" => 422, "msg" => "El comprobante ya esta anulado."];
        }
        if ($comp["estado"] !== "EMITIDA") {
            return ["codigo" => 422, "msg" => "Solo se pueden anular comprobantes emitidos."];
        }

        $config = self::ctrConfigNubeFact();
        if (trim($config["ruta"]) === "" || trim($config["token"]) === "") {
            return ["codigo" => 422, "msg" => "Configura la ruta y el token de NubeFact en Configuracion."];
        }

        $payload = NubeFact::construirAnulacion($comp, $motivo);
        $envio = NubeFact::enviarAnulacion($config["ruta"], $config["token"], $payload);

        if (!$envio["ok"]) {
            /* La baja no se pudo comunicar: se registra como PENDIENTE y el
               comprobante NO se marca como anulado. */
            ModeloComprobantes::mdlRegistrarAnulacion((int)$id, [
                "estado" => "EMITIDA",
                "anulado" => 0,
                "motivo" => $motivo,
                "anulacion_estado" => "PENDIENTE",
                "json" => $envio["raw"],
                "sunat_ticket_numero" => null,
                "enlace" => null,
                "enlace_del_pdf" => null,
                "enlace_del_xml" => null,
                "enlace_del_cdr" => null,
            ]);

            auditar("ANULAR_COMPROBANTE_ERROR", "comprobantes_electronicos", (int)$id, $envio["error"]);

            return [
                "codigo" => 422,
                "msg" => "No se pudo comunicar la baja a NubeFact: " . $envio["error"]
                    . " El comprobante queda pendiente de verificacion.",
                "id" => (int)$id,
                "anulacion_estado" => "PENDIENTE",
            ];
        }

        $respuesta = is_array($envio["respuesta"]) ? $envio["respuesta"] : [];
        $campos = self::ctrCamposRespuesta($respuesta);
        $aceptada = $campos["aceptada_por_sunat"];
        $estadoAnulacion = ($aceptada === 1) ? "ACEPTADA" : "PENDIENTE";

        ModeloComprobantes::mdlRegistrarAnulacion((int)$id, [
            "estado" => $estadoAnulacion === "ACEPTADA" ? "ANULADA" : "EMITIDA",
            "anulado" => $estadoAnulacion === "ACEPTADA" ? 1 : 0,
            "motivo" => $motivo,
            "anulacion_estado" => $estadoAnulacion,
            "json" => $envio["raw"],
            "sunat_ticket_numero" => $campos["sunat_ticket_numero"],
            "enlace" => $campos["enlace"],
            "enlace_del_pdf" => $campos["enlace_del_pdf"],
            "enlace_del_xml" => $campos["enlace_del_xml"],
            "enlace_del_cdr" => $campos["enlace_del_cdr"],
        ]);

        auditar("ANULAR_COMPROBANTE", "comprobantes_electronicos", (int)$id, [
            "motivo" => $motivo,
            "anulacion_estado" => $estadoAnulacion,
        ]);

        if ($estadoAnulacion === "ACEPTADA") {
            return [
                "codigo" => 200,
                "msg" => "Comunicacion de baja aceptada por SUNAT.",
                "id" => (int)$id,
                "anulacion_estado" => $estadoAnulacion,
            ];
        }

        return [
            "codigo" => 422,
            "msg" => "La baja fue enviada pero SUNAT todavia no la confirma. "
                . "El comprobante queda pendiente: usa 'Consultar baja' para verificarla.",
            "id" => (int)$id,
            "anulacion_estado" => $estadoAnulacion,
        ];
    }
}
