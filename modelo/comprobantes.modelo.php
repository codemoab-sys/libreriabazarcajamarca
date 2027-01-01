<?php

require_once __DIR__ . "/conexion.php";
require_once __DIR__ . "/series.modelo.php";

/*=============================================
COMPROBANTES ELECTRONICOS (NubeFact)

Estados:
  PENDIENTE      -> NubeFact aun no confirma la respuesta de SUNAT
  ENVIANDO       -> enviado, sin respuesta confirmada
  EMITIDA        -> aceptado por SUNAT
  RECHAZADA      -> SUNAT / NubeFact rechazo el documento
  ERROR          -> error en el envio (respuesta HTTP con error)
  SIN_RESPUESTA  -> se perdio la conexion: el estado es desconocido
  ANULADA        -> comunicacion de baja aceptada
=============================================*/

class ModeloComprobantes
{
    const ESTADOS_RECUPERABLES = ["ENVIANDO", "ERROR", "SIN_RESPUESTA", "PENDIENTE"];

    /*---------------------------------------------
    LECTURA
    ---------------------------------------------*/

    static public function mdlMostrar($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT ce.*, v.codigo AS venta_codigo, v.fecha AS venta_fecha, v.estado AS venta_estado,
                    v.total AS venta_total, c.nombre AS cliente_nombre, u.nombre AS usuario_nombre
             FROM comprobantes_electronicos ce
             JOIN ventas v ON v.id = ce.id_venta
             JOIN clientes c ON c.id = v.id_cliente
             JOIN usuarios u ON u.id = ce.id_usuario
             WHERE ce.id = :id LIMIT 1"
        );
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlMostrarPorVenta($idVenta)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT * FROM comprobantes_electronicos WHERE id_venta = :id_venta LIMIT 1"
        );
        $stmt->bindParam(":id_venta", $idVenta, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlListar($filtros = [])
    {
        $sql = "SELECT ce.id, ce.id_venta, ce.tipo_de_comprobante, ce.serie, ce.numero,
                       ce.estado, ce.cliente_denominacion, ce.total, ce.fecha_emision,
                       ce.aceptada_por_sunat, ce.enlace_del_pdf, ce.enlace, ce.fecha_registro,
                       ce.anulado, ce.anulacion_estado, ce.intentos, ce.ultimo_intento,
                       v.codigo AS venta_codigo
                FROM comprobantes_electronicos ce
                JOIN ventas v ON v.id = ce.id_venta
                WHERE ce.tipo_de_comprobante IN (1, 2)";
        $params = [];
        if (!empty($filtros["estado"])) {
            $sql .= " AND ce.estado = :estado";
            $params[":estado"] = $filtros["estado"];
        }
        if (!empty($filtros["fecha_desde"])) {
            $sql .= " AND ce.fecha_emision >= :desde";
            $params[":desde"] = $filtros["fecha_desde"];
        }
        if (!empty($filtros["fecha_hasta"])) {
            $sql .= " AND ce.fecha_emision <= :hasta";
            $params[":hasta"] = $filtros["fecha_hasta"];
        }
        $sql .= " ORDER BY ce.id DESC LIMIT 200";
        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;
        return $filas;
    }

    /*---------------------------------------------
    VENTAS PENDIENTES DE COMPROBANTE

    Incluye las ventas que aun no tienen comprobante y tambien las que
    lo tienen en estado recuperable (ENVIANDO / ERROR / SIN_RESPUESTA / PENDIENTE),
    que antes quedaban bloqueadas sin possibility de reintento.
    ---------------------------------------------*/
    static public function mdlVentasSinComprobante($filtros = [])
    {
        $sql = "SELECT v.id, v.codigo, v.fecha, v.total, v.estado, v.tipo_comprobante,
                       c.nombre AS cliente_nombre, c.tipo_documento, c.numero_documento,
                       ce.id AS id_comprobante, ce.serie, ce.numero AS numero_comprobante,
                       ce.estado AS estado_comprobante, ce.intentos, ce.ultimo_intento
                FROM ventas v
                JOIN clientes c ON c.id = v.id_cliente
                LEFT JOIN comprobantes_electronicos ce ON ce.id_venta = v.id
                WHERE v.estado = 'CONFIRMADA'
                  AND v.tipo_comprobante IN ('BOLETA', 'FACTURA')
                  AND (ce.id IS NULL OR ce.estado IN ('ENVIANDO','ERROR','SIN_RESPUESTA','PENDIENTE'))";
        $params = [];
        if (!empty($filtros["fecha_desde"])) {
            $sql .= " AND DATE(v.fecha) >= :desde";
            $params[":desde"] = $filtros["fecha_desde"];
        }
        if (!empty($filtros["fecha_hasta"])) {
            $sql .= " AND DATE(v.fecha) <= :hasta";
            $params[":hasta"] = $filtros["fecha_hasta"];
        }
        $sql .= " ORDER BY v.id DESC LIMIT 200";
        $stmt = Conexion::conectar()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;
        return $filas;
    }

    /*---------------------------------------------
    ESCRITURA
    ---------------------------------------------*/

    static public function mdlCrearPendiente($datos)
    {
        $stmt = Conexion::conectar()->prepare(
            "INSERT INTO comprobantes_electronicos
             (id_venta, tipo_de_comprobante, serie, numero, codigo_unico, estado,
              cliente_tipo_de_documento, cliente_numero_de_documento, cliente_denominacion,
              cliente_direccion, cliente_email, fecha_emision, moneda, subtotal, total_igv,
              total, id_usuario)
             VALUES
             (:id_venta, :tipo, :serie, :numero, :codigo_unico, 'ENVIANDO',
              :ctd, :cnd, :cdn, :dir, :email, :fecha, :moneda, :subtotal, :igv, :total, :usuario)"
        );
        foreach ([
            ":id_venta" => $datos["id_venta"],
            ":tipo" => $datos["tipo_de_comprobante"],
            ":serie" => $datos["serie"],
            ":numero" => $datos["numero"],
            ":codigo_unico" => $datos["codigo_unico"],
            ":ctd" => $datos["cliente_tipo_de_documento"],
            ":cnd" => $datos["cliente_numero_de_documento"],
            ":cdn" => $datos["cliente_denominacion"],
            ":dir" => $datos["cliente_direccion"],
            ":email" => $datos["cliente_email"],
            ":fecha" => $datos["fecha_emision"],
            ":moneda" => $datos["moneda"],
            ":subtotal" => $datos["subtotal"],
            ":igv" => $datos["total_igv"],
            ":total" => $datos["total"],
            ":usuario" => $datos["id_usuario"],
        ] as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $ok = $stmt->execute();
        $id = $ok ? (int)Conexion::conectar()->lastInsertId() : 0;
        $stmt = null;
        return $id;
    }

    static public function mdlActualizarRespuesta($id, $datos)
    {
        $aceptada = $datos["aceptada_por_sunat"] ?? null;

        $sql = "UPDATE comprobantes_electronicos SET
                  estado = :estado,
                  json_enviado = :json_enviado,
                  json_respuesta = :json_respuesta,
                  enlace = COALESCE(NULLIF(:enlace, ''), enlace),
                  enlace_del_pdf = COALESCE(NULLIF(:pdf, ''), enlace_del_pdf),
                  enlace_del_xml = COALESCE(NULLIF(:xml, ''), enlace_del_xml),
                  enlace_del_cdr = COALESCE(NULLIF(:cdr, ''), enlace_del_cdr),
                  sunat_ticket_numero = :ticket,
                  aceptada_por_sunat = :aceptada,
                  sunat_responsecode = :rc,
                  sunat_description = :desc,
                  sunat_note = :note,
                  sunat_soap_error = :soap,
                  anulado = :anulado,
                  cadena_para_codigo_qr = :qr,
                  codigo_hash = :hash,
                  intentos = intentos + 1,
                  ultimo_intento = NOW(),
                  fecha_actualizacion = NOW()
                WHERE id = :id";
        $stmt = Conexion::conectar()->prepare($sql);
        $stmt->bindValue(":estado", $datos["estado"]);
        $stmt->bindValue(":json_enviado", $datos["json_enviado"] ?? null);
        $stmt->bindValue(":json_respuesta", $datos["json_respuesta"] ?? null);
        $stmt->bindValue(":enlace", $datos["enlace"] ?? null);
        $stmt->bindValue(":pdf", $datos["enlace_del_pdf"] ?? null);
        $stmt->bindValue(":xml", $datos["enlace_del_xml"] ?? null);
        $stmt->bindValue(":cdr", $datos["enlace_del_cdr"] ?? null);
        $stmt->bindValue(":ticket", $datos["sunat_ticket_numero"] ?? null);
        $stmt->bindValue(
            ":aceptada",
            $aceptada,
            $aceptada === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmt->bindValue(":rc", $datos["sunat_responsecode"] ?? null);
        $stmt->bindValue(":desc", $datos["sunat_description"] ?? null);
        $stmt->bindValue(":note", $datos["sunat_note"] ?? null);
        $stmt->bindValue(":soap", $datos["sunat_soap_error"] ?? null);
        $stmt->bindValue(":anulado", (int)($datos["anulado"] ?? 0), PDO::PARAM_INT);
        $stmt->bindValue(":qr", $datos["cadena_para_codigo_qr"] ?? null);
        $stmt->bindValue(":hash", $datos["codigo_hash"] ?? null);
        $stmt->bindValue(":id", $id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }

    /*---------------------------------------------
    ACTUALIZA EL COMPROBANTE CON LA RESPUESTA DE
    UNA CONSULTA (operacion 2 de NubeFact).
    No genera un intento de emision: solo refleja el estado real.
    ---------------------------------------------*/
    static public function mdlActualizarConsulta($id, $datos)
    {
        $aceptada = $datos["aceptada_por_sunat"] ?? null;

        $sql = "UPDATE comprobantes_electronicos SET
                  estado = :estado,
                  json_respuesta = :json_respuesta,
                  enlace = COALESCE(NULLIF(:enlace, ''), enlace),
                  enlace_del_pdf = COALESCE(NULLIF(:pdf, ''), enlace_del_pdf),
                  enlace_del_xml = COALESCE(NULLIF(:xml, ''), enlace_del_xml),
                  enlace_del_cdr = COALESCE(NULLIF(:cdr, ''), enlace_del_cdr),
                  sunat_ticket_numero = COALESCE(NULLIF(:ticket, ''), sunat_ticket_numero),
                  aceptada_por_sunat = :aceptada,
                  sunat_responsecode = :rc,
                  sunat_description = :desc,
                  sunat_note = :note,
                  sunat_soap_error = :soap,
                  anulado = :anulado,
                  cadena_para_codigo_qr = :qr,
                  codigo_hash = :hash,
                  ultimo_intento = NOW(),
                  fecha_actualizacion = NOW()
                WHERE id = :id";
        $stmt = Conexion::conectar()->prepare($sql);
        $stmt->bindValue(":estado", $datos["estado"]);
        $stmt->bindValue(":json_respuesta", $datos["json_respuesta"] ?? null);
        $stmt->bindValue(":enlace", $datos["enlace"] ?? null);
        $stmt->bindValue(":pdf", $datos["enlace_del_pdf"] ?? null);
        $stmt->bindValue(":xml", $datos["enlace_del_xml"] ?? null);
        $stmt->bindValue(":cdr", $datos["enlace_del_cdr"] ?? null);
        $stmt->bindValue(":ticket", $datos["sunat_ticket_numero"] ?? null);
        $stmt->bindValue(
            ":aceptada",
            $aceptada,
            $aceptada === null ? PDO::PARAM_NULL : PDO::PARAM_INT
        );
        $stmt->bindValue(":rc", $datos["sunat_responsecode"] ?? null);
        $stmt->bindValue(":desc", $datos["sunat_description"] ?? null);
        $stmt->bindValue(":note", $datos["sunat_note"] ?? null);
        $stmt->bindValue(":soap", $datos["sunat_soap_error"] ?? null);
        $stmt->bindValue(":anulado", (int)($datos["anulado"] ?? 0), PDO::PARAM_INT);
        $stmt->bindValue(":qr", $datos["cadena_para_codigo_qr"] ?? null);
        $stmt->bindValue(":hash", $datos["codigo_hash"] ?? null);
        $stmt->bindValue(":id", $id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }

    /*---------------------------------------------
    REASIGNA SERIE Y NUMERO A UN COMPROBANTE

    Se usa cuando el documento anterior fue RECHAZADO por SUNAT: nunca
    llego a emitirse, por lo que se reintenta la misma venta con un
    correlativo nuevo sobre la misma fila (se conserva el historial).
    ---------------------------------------------*/
    static public function mdlReasignarNumero($id, $serie, $numero, $codigoUnico)
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE comprobantes_electronicos
             SET serie = :serie, numero = :numero, codigo_unico = :codigo_unico,
                 estado = 'ENVIANDO', fecha_actualizacion = NOW()
             WHERE id = :id"
        );
        $stmt->bindValue(":serie", $serie);
        $stmt->bindValue(":numero", (int)$numero, PDO::PARAM_INT);
        $stmt->bindValue(":codigo_unico", $codigoUnico);
        $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }

    /*---------------------------------------------
    REGISTRA LA COMUNICACION DE BAJA

    El comprobante solo se marca como ANULADA cuando NubeFact/SUNAT
    confirma la baja. Si la API falla, queda PENDIENTE para poder
    verificar despues (operacion 4).
    ---------------------------------------------*/
    static public function mdlRegistrarAnulacion($id, $datos)
    {
        $sql = "UPDATE comprobantes_electronicos SET
                  estado = :estado,
                  anulado = :anulado,
                  anulacion_motivo = :motivo,
                  anulacion_estado = :estado_anulacion,
                  anulacion_json = :json,
                  sunat_ticket_numero = :ticket,
                  enlace = COALESCE(:enlace, enlace),
                  enlace_del_pdf = COALESCE(:pdf, enlace_del_pdf),
                  enlace_del_xml = COALESCE(:xml, enlace_del_xml),
                  enlace_del_cdr = COALESCE(:cdr, enlace_del_cdr),
                  fecha_actualizacion = NOW()
                WHERE id = :id";
        $stmt = Conexion::conectar()->prepare($sql);
        $stmt->bindValue(":estado", $datos["estado"]);
        $stmt->bindValue(":anulado", (int)($datos["anulado"] ?? 0), PDO::PARAM_INT);
        $stmt->bindValue(":motivo", $datos["motivo"] ?? null);
        $stmt->bindValue(":estado_anulacion", $datos["anulacion_estado"]);
        $stmt->bindValue(":json", $datos["json"] ?? null);
        $stmt->bindValue(":ticket", $datos["sunat_ticket_numero"] ?? null);
        $stmt->bindValue(":enlace", $datos["enlace"] ?? null);
        $stmt->bindValue(":pdf", $datos["enlace_del_pdf"] ?? null);
        $stmt->bindValue(":xml", $datos["enlace_del_xml"] ?? null);
        $stmt->bindValue(":cdr", $datos["enlace_del_cdr"] ?? null);
        $stmt->bindValue(":id", $id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }

    /*---------------------------------------------
    MARCA EL COMPROBANTE COMO ANULADO LOCALMENTE
    (usado cuando la baja ya fue aceptada en SUNAT)
    ---------------------------------------------*/
    static public function mdlMarcarAnulado($id, $motivo, $estadoAnulacion = "ACEPTADA")
    {
        $stmt = Conexion::conectar()->prepare(
            "UPDATE comprobantes_electronicos
             SET estado = 'ANULADA', anulado = 1,
                 anulacion_motivo = :motivo,
                 anulacion_estado = :estado_anulacion,
                 fecha_actualizacion = NOW()
             WHERE id = :id"
        );
        $stmt->bindValue(":motivo", $motivo);
        $stmt->bindValue(":estado_anulacion", $estadoAnulacion);
        $stmt->bindValue(":id", $id, PDO::PARAM_INT);
        $ok = $stmt->execute();
        $stmt = null;
        return $ok;
    }
}
