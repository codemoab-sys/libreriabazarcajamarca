<?php

/*=============================================
CLIENTE NUBEFACT (cURL)

Implementa las 4 operaciones de la API oficial:
  1. generar_comprobante   -> emitir factura / boleta
  2. consultar_comprobante -> consultar estado de un comprobante
  3. generar_anulacion    -> comunicacion de baja
  4. consultar_anulacion  -> consultar estado de la comunicacion de baja

Referencia: "GUIA-FACTURACION-ELECTRONICA-NUBEFACT-DOC-API JSON V1.txt"
(estructure JSON, codigos y validaciones tomados de ese documento).
=============================================*/

class NubeFact
{
    /*---------------------------------------------
    ENVIO GENERICO
    Devuelve: ok, http, respuesta, error, raw
    ---------------------------------------------*/
    static public function enviar($ruta, $token, $payload)
    {
        $resultado = [
            "ok" => false,
            "http" => 0,
            "respuesta" => null,
            "error" => "",
            "raw" => "",
        ];

        $ruta = trim((string)$ruta);
        if ($ruta === "" || trim($token) === "") {
            $resultado["error"] = "Configura la ruta y el token de NubeFact en Configuracion.";
            return $resultado;
        }

        $esquemaRuta = strtolower((string)parse_url($ruta, PHP_URL_SCHEME));
        if (!filter_var($ruta, FILTER_VALIDATE_URL) || $esquemaRuta !== "https") {
            $resultado["error"] = "La ruta de NubeFact debe ser una URL HTTPS válida.";
            return $resultado;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $resultado["error"] = "No se pudo serializar el JSON: " . json_last_error_msg();
            return $resultado;
        }

        $ch = curl_init($ruta);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: " . trim($token),
            "Content-Type: application/json",
        ]);

        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $resultado["http"] = $http;
        $resultado["raw"] = $raw === false ? "" : (string)$raw;

        if ($raw === false) {
            /* http = 0: se perdio la conexion o se agoto el tiempo de espera.
               La peticion pudo haber llegado a NubeFact, por lo que el
               comprobante queda en estado SIN_RESPUESTA y debe verificarse
               antes de reenviar (nunca se reenvia a ciegas). */
            $resultado["error"] = "Error de conexion con NubeFact: " . $curlError;
            return $resultado;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $resultado["error"] = "Respuesta no valida de NubeFact (HTTP " . $http . ").";
            return $resultado;
        }

        $resultado["respuesta"] = $decoded;

        if ($http === 401 || $http === 403) {
            $resultado["error"] = "Token de NubeFact invalido o sin permisos (HTTP " . $http . ").";
            return $resultado;
        }

        if ($http >= 400) {
            $resultado["error"] = $decoded["errors"] ?? $decoded["error"] ?? ("Error HTTP " . $http);
            return $resultado;
        }
        if (isset($decoded["errors"]) && $decoded["errors"] !== "" && $decoded["errors"] !== null) {
            $resultado["error"] = (string)$decoded["errors"];
            return $resultado;
        }
        if (isset($decoded["error"]) && $decoded["error"] !== "" && $decoded["error"] !== null) {
            $resultado["error"] = (string)$decoded["error"];
            return $resultado;
        }

        $resultado["ok"] = true;
        return $resultado;
    }

    /*---------------------------------------------
    CONSTRUCCION DEL JSON DE COMPROBANTE
    ---------------------------------------------*/
    static public function construirComprobante($venta, $detalle, $cliente, $tipoComprobante, $serie, $numero, $config)
    {
        $tipoComprobante = strtoupper($tipoComprobante) === "FACTURA" ? "FACTURA" : "BOLETA";
        $tipoNube = $tipoComprobante === "FACTURA" ? 1 : 2;

        $porcentajeIgv = (float)($config["porcentaje_igv"] ?? 18);
        if ($porcentajeIgv <= 0 || $porcentajeIgv > 100) {
            $porcentajeIgv = 18.00;
        }
        $factor = 1 + ($porcentajeIgv / 100);

        $items = [];
        $totalGravada = 0;
        $totalIgv = 0;
        $total = 0;

        foreach ($detalle as $linea) {
            /* NubeFact aplica el descuento ANTES de los impuestos, por lo que
               el descuento se envia en su equivalente sin IGV. El subtotal
               enviado es exactamente valor_unitario * cantidad - descuento. */
            $descuentoBase = round((float)$linea["descuento"] / $factor, 2);

            /* PRESENTACION: la linea se envia tal cual se capturo en el POS
               (ej. 1 PAQUETE) con la UNIDAD DE MEDIDA de la presentacion
               (PAQ, CJA, NIU...). El stock y el kardex se manejan por
               separado en unidades base (cantidad x factor). */
            $cantidad = (float)$linea["cantidad"];
            $valorUnitario = (float)$linea["valor_unitario"];
            $precioUnitario = (float)$linea["precio_unitario"];
            $unidadLinea = !empty($linea["presentacion_unidad"])
                ? $linea["presentacion_unidad"]
                : ($linea["unidad_medida"] ?: "NIU");

            $items[] = [
                "unidad_de_medida" => $unidadLinea,
                "codigo" => $linea["producto_codigo"] ?: "",
                "codigo_producto_sunat" => $linea["codigo_producto_sunat"] ?? "",
                "descripcion" => $linea["producto_nombre"],
                "cantidad" => $cantidad,
                "valor_unitario" => $valorUnitario,
                "precio_unitario" => $precioUnitario,
                "descuento" => $descuentoBase,
                "subtotal" => (float)$linea["subtotal"],
                "tipo_de_igv" => (int)$linea["tipo_igv"],
                "igv" => (float)$linea["igv"],
                "total" => (float)$linea["total"],
                "anticipo_regularizacion" => false,
                "anticipo_documento_serie" => "",
                "anticipo_documento_numero" => "",
            ];
            $totalGravada += (float)$linea["subtotal"];
            $totalIgv += (float)$linea["igv"];
            $total += (float)$linea["total"];
        }

        /* Fecha de emision: la de la venta (SUNAT admite emitir bienes
           dentro de los 3 dias calendario siguientes a la venta).
           Si la fecha de venta es invalida o esta en el futuro se usa la actual. */
        $fechaVenta = strtotime((string)$venta["fecha"]);
        if ($fechaVenta === false || $fechaVenta > time()) {
            $fechaEmision = date("d-m-Y");
        } else {
            $fechaEmision = date("d-m-Y", $fechaVenta);
        }

        $medioPago = self::ctrMedioPago($venta);
        $observaciones = mb_substr(trim((string)($venta["observacion"] ?? "")), 0, 250);

        $payload = [
            "operacion" => "generar_comprobante",
            "tipo_de_comprobante" => $tipoNube,
            "serie" => $serie,
            "numero" => (int)$numero,
            "sunat_transaction" => (int)($config["sunat_transaction"] ?? 1),
            "cliente_tipo_de_documento" => $cliente["tipo_documento"],
            "cliente_numero_de_documento" => ($cliente["tipo_documento"] === "-" || $cliente["numero_documento"] === "00000000")
                ? "varios" : $cliente["numero_documento"],
            "cliente_denominacion" => $cliente["nombre"],
            "cliente_direccion" => $cliente["direccion"] ?: "",
            "cliente_email" => $cliente["email"] ?: "",
            "cliente_email_1" => "",
            "cliente_email_2" => "",
            "fecha_de_emision" => $fechaEmision,
            "fecha_de_vencimiento" => "",
            "moneda" => 1,
            "tipo_de_cambio" => "",
            "porcentaje_de_igv" => number_format($porcentajeIgv, 2, ".", ""),
            "descuento_global" => "",
            "total_descuento" => "",
            "total_anticipo" => "",
            "total_gravada" => round($totalGravada, 2),
            "total_inafecta" => "",
            "total_exonerada" => "",
            "total_igv" => round($totalIgv, 2),
            "total_gratuita" => "",
            "total_otros_cargos" => "",
            "total_isc" => "",
            "total" => round($total, 2),
            "percepcion_tipo" => "",
            "percepcion_base_imponible" => "",
            "total_percepcion" => "",
            "total_incluido_percepcion" => "",
            "retencion_tipo" => "",
            "retencion_base_imponible" => "",
            "total_retencion" => "",
            "total_impuestos_bolsas" => "",
            "detraccion" => false,
            "observaciones" => $observaciones,
            "documento_que_se_modifica_tipo" => "",
            "documento_que_se_modifica_serie" => "",
            "documento_que_se_modifica_numero" => "",
            "tipo_de_nota_de_credito" => "",
            "tipo_de_nota_de_debito" => "",
            "enviar_automaticamente_a_la_sunat" => (bool)$config["enviar_sunat"],
            "enviar_automaticamente_al_cliente" => (bool)$config["enviar_cliente"],
            "codigo_unico" => $config["codigo_unico"],
            "condiciones_de_pago" => "",
            "medio_de_pago" => $medioPago,
            "cancelado" => true,
            "placa_vehiculo" => "",
            "orden_compra_servicio" => "",
            "formato_de_pdf" => $config["formato_pdf"] ?: "",
            "generado_por_contingencia" => false,
            "bienes_region_selva" => false,
            "servicios_region_selva" => false,
            "items" => $items,
        ];

        return $payload;
    }

    /*---------------------------------------------
    MEDIO DE PAGO (texto libre segun la guia)
    Un solo campo con todos los metodos:
      "EFECTIVO [CONTADO]: S/50.00; YAPE/PLIN/ETC [CONTADO]: S/10.00"
    ---------------------------------------------*/
    static private function ctrMedioPago($venta)
    {
        $partes = [];
        foreach (($venta["pagos"] ?? []) as $pago) {
            $nombre = strtoupper(trim((string)($pago["metodo"] ?? "")));
            if ($nombre === "") {
                continue;
            }
            $monto = number_format((float)($pago["monto"] ?? 0), 2, ".", "");
            $partes[] = $nombre . " [CONTADO]: S/" . $monto;
        }
        if (!$partes) {
            return "";
        }
        return mb_substr(implode("; ", $partes), 0, 250);
    }

    /*---------------------------------------------
    ANULACION (COMUNICACION DE BAJA)
    ---------------------------------------------*/
    static public function construirAnulacion($comprobante, $motivo)
    {
        return [
            "operacion" => "generar_anulacion",
            "tipo_de_comprobante" => (int)$comprobante["tipo_de_comprobante"],
            "serie" => $comprobante["serie"],
            "numero" => (int)$comprobante["numero"],
            "motivo" => $motivo ?: "ANULACION",
            "codigo_unico" => $comprobante["codigo_unico"],
        ];
    }

    static public function enviarAnulacion($ruta, $token, $payload)
    {
        return self::enviar($ruta, $token, $payload);
    }

    /*---------------------------------------------
    CONSULTA DE COMPROBANTE (operacion 2)
    Sirve para verificar si un comprobante llego a emitirse
    cuando la respuesta original se perdio.
    ---------------------------------------------*/
    static public function construirConsulta($comprobante)
    {
        return [
            "operacion" => "consultar_comprobante",
            "tipo_de_comprobante" => (int)$comprobante["tipo_de_comprobante"],
            "serie" => $comprobante["serie"],
            "numero" => (int)$comprobante["numero"],
        ];
    }

    static public function consultarComprobante($ruta, $token, $comprobante)
    {
        return self::enviar($ruta, $token, self::construirConsulta($comprobante));
    }

    /*---------------------------------------------
    CONSULTA DE ANULACION (operacion 4)
    ---------------------------------------------*/
    static public function construirConsultaAnulacion($comprobante)
    {
        return [
            "operacion" => "consultar_anulacion",
            "tipo_de_comprobante" => (int)$comprobante["tipo_de_comprobante"],
            "serie" => $comprobante["serie"],
            "numero" => (int)$comprobante["numero"],
        ];
    }

    static public function consultarAnulacion($ruta, $token, $comprobante)
    {
        return self::enviar($ruta, $token, self::construirConsultaAnulacion($comprobante));
    }
}
