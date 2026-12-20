<?php

require_once __DIR__ . "/configuracion.modelo.php";

/*=============================================
CONSULTA DE DNI / RUC (apis.net.pe)

Servicio global: lo usan clientes, proveedores y
cualquier modulo que necesite validar un documento.
El token se guarda cifrado en la tabla `configuracion`
(clave apis_net_pe_token); nunca va en el codigo.
=============================================*/

class ConsultaDocumento
{
    const URL_BASE = "https://api.apis.net.pe/v1/";
    const REFERER = "https://apis.net.pe/consulta-ruc-api";

    /* Devuelve ["ok" => bool, "msg" => string, "datos" => array] */
    static public function consultar($tipo, $numero)
    {
        $tipo = strtoupper(trim((string)$tipo));
        $numero = preg_replace('/\s+/', '', (string)$numero);

        if ($tipo === "DNI" || $tipo === "1") {
            $recurso = "dni";
            if (!preg_match('/^\d{8}$/', $numero)) {
                return self::error("El DNI debe tener 8 digitos.");
            }
        } elseif ($tipo === "RUC" || $tipo === "6") {
            $recurso = "ruc";
            if (!preg_match('/^\d{11}$/', $numero)) {
                return self::error("El RUC debe tener 11 digitos.");
            }
        } else {
            return self::error("Solo se puede consultar DNI o RUC.");
        }

        $token = ModeloConfiguracion::mdlValorSecuro("apis_net_pe_token", "");
        if ($token === "") {
            return self::error("Configura el token de consulta de DNI/RUC en Configuracion.");
        }

        $ch = curl_init(self::URL_BASE . $recurso . "?numero=" . $numero);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $token,
                "Referer: " . self::REFERER,
                "Accept: application/json",
            ],
        ]);

        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            error_log("ConsultaDocumento: " . $curlError);
            return self::error("No se pudo conectar con el servicio de consulta. Intenta de nuevo.");
        }

        $json = json_decode((string)$raw, true);

        if ($http === 401 || $http === 403) {
            return self::error("El token de consulta es invalido o no tiene permisos.");
        }
        if ($http === 404 || $http === 422) {
            return self::error("No se encontro informacion para ese " . strtoupper($recurso) . ".");
        }
        if ($http === 429) {
            return self::error("Se supero el limite de consultas. Intenta mas tarde.");
        }
        if ($http >= 400 || !is_array($json)) {
            return self::error("El servicio de consulta no respondio correctamente (HTTP " . $http . ").");
        }

        $nombre = trim((string)($json["nombre"] ?? ""));
        if ($nombre === "") {
            $nombre = trim(implode(" ", array_filter([
                $json["apellidoPaterno"] ?? "",
                $json["apellidoMaterno"] ?? "",
                $json["nombres"] ?? "",
            ])));
        }
        if ($nombre === "") {
            return self::error("No se encontro informacion para ese " . strtoupper($recurso) . ".");
        }

        $direccion = trim((string)($json["direccion"] ?? ""));
        $partes = array_filter([
            $json["distrito"] ?? "",
            $json["provincia"] ?? "",
            $json["departamento"] ?? "",
        ], function ($p) {
            return trim((string)$p) !== "" && trim((string)$p) !== "-";
        });

        return [
            "ok" => true,
            "msg" => "Datos encontrados.",
            "datos" => [
                "tipo_documento" => $recurso === "ruc" ? "6" : "1",
                "numero_documento" => $numero,
                "nombre" => mb_strtoupper($nombre, "UTF-8"),
                "direccion" => $direccion === "-" ? "" : $direccion,
                "ubigeo" => preg_match('/^\d{6}$/', (string)($json["ubigeo"] ?? "")) ? $json["ubigeo"] : "",
                "ubicacion" => implode(" - ", $partes),
                "estado" => (string)($json["estado"] ?? ""),
                "condicion" => (string)($json["condicion"] ?? ""),
            ],
        ];
    }

    static private function error($msg)
    {
        return ["ok" => false, "msg" => $msg, "datos" => []];
    }
}
