<?php

require_once __DIR__ . "/../modelo/caja.modelo.php";
require_once __DIR__ . "/../modelo/usuarios.modelo.php";

/*=============================================
CONTROLADOR DE CAJA
=============================================*/

class ControladorCaja
{
    const TIPOS_MOVIMIENTO = ["INGRESO", "EGRESO", "VENTA"];

    /*---------------------------------------------
    ESTADO COMPLETO DE LA CAJA (para la vista)
    ---------------------------------------------*/
    static public function ctrEstado()
    {
        $apertura = ModeloCaja::mdlAperturaAbierta();
        $metodos = ModeloCaja::mdlMetodosPago();

        if (!$apertura) {
            return [
                "ok" => true,
                "abierta" => false,
                "apertura" => null,
                "resumen" => null,
                "metodos" => $metodos,
                "movimientos" => [],
            ];
        }

        $resumen = self::ctrResumenApertura($apertura["id"]);
        $movimientos = ModeloCaja::mdlListarMovimientos([
            "id_apertura" => (int)$apertura["id"],
            "pagina" => 1,
            "porPagina" => 15,
        ]);

        return [
            "ok" => true,
            "abierta" => true,
            "apertura" => $apertura,
            "resumen" => $resumen,
            "metodos" => $metodos,
            "movimientos" => $movimientos["datos"],
            "total_movimientos" => $movimientos["total"],
        ];
    }

    static public function ctrResumenApertura($idApertura)
    {
        $apertura = ModeloCaja::mdlObtenerApertura((int)$idApertura);
        if (!$apertura) {
            return null;
        }
        $resumen = ModeloCaja::mdlResumen((int)$idApertura);
        $inicial = (float)$apertura["monto_inicial"];

        $efectivoMov = (float)$resumen["efectivo_mov"];
        $digital = (float)$resumen["digital"];

        return [
            "monto_inicial" => $inicial,
            "ingresos" => (float)$resumen["ingresos"],
            "egresos" => (float)$resumen["egresos"],
            "ventas" => (float)$resumen["ventas"],
            "operaciones" => (int)$resumen["operaciones"],
            "efectivo_mov" => $efectivoMov,
            "digital" => $digital,
            "efectivo_esperado" => round($inicial + $efectivoMov, 2),
            "ingresos_totales" => round($inicial + $resumen["ingresos"] - $resumen["egresos"] + $resumen["ventas"], 2),
            "por_metodo" => ModeloCaja::mdlResumenPorMetodo((int)$idApertura),
        ];
    }

    /*---------------------------------------------
    ABRIR CAJA
    ---------------------------------------------*/
    static public function ctrAbrir($montoInicial, $idUsuario, $numeroReferencia = '')
    {
        $montoInicial = soloNumero($montoInicial, -1);
        if ($montoInicial < 0) {
            return ["ok" => false, "msg" => "El monto inicial no puede ser negativo."];
        }
        if (round($montoInicial, 2) > 999999) {
            return ["ok" => false, "msg" => "El monto inicial es demasiado alto."];
        }

        $idVendedor = (int)$idUsuario;
        if ($idVendedor <= 0) {
            $idVendedor = (int)($_SESSION["id"] ?? 0);
        }
        $vendedor = ModeloUsuarios::mdlObtener($idVendedor);
        if (!$vendedor || (int)$vendedor["estado"] !== 1
            || !in_array($vendedor["perfil"], ["SuperAdministrador", "Administrador", "Ventas", "Caja"], true)) {
            return ["ok" => false, "msg" => "El vendedor seleccionado no es válido."];
        }

        $referencia = trim((string)$numeroReferencia);
        if ($referencia !== "" && !preg_match('/^[A-Za-z0-9\-\/]{1,10}$/', $referencia)) {
            return ["ok" => false, "msg" => "El número de referencia debe tener hasta 10 caracteres (letras, números, - o /)."];
        }

        if (ModeloCaja::mdlAperturaAbierta()) {
            return ["ok" => false, "msg" => "Ya hay una caja abierta. Ciérrala antes de abrir otra."];
        }

        $resultado = ModeloCaja::mdlAbrir(round($montoInicial, 2), $idVendedor, $referencia);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo abrir la caja."];
        }

        auditar("CAJA_ABRIR", "caja_aperturas", $resultado["id"], [
            "monto_inicial" => round($montoInicial, 2),
            "id_vendedor" => $idVendedor,
            "numero_referencia" => $referencia,
        ]);
        return [
            "ok" => true,
            "msg" => "Caja abierta correctamente.",
            "id" => $resultado["id"],
        ];
    }

    /*---------------------------------------------
    CERRAR CAJA (arqueo)
    ---------------------------------------------*/
    static public function ctrCerrar($montoContado, $observaciones, $idUsuario)
    {
        $apertura = ModeloCaja::mdlAperturaAbierta();
        if (!$apertura) {
            return ["ok" => false, "msg" => "No hay ninguna caja abierta."];
        }

        $contado = soloNumero($montoContado, -1);
        if ($contado < 0) {
            return ["ok" => false, "msg" => "Ingresa el monto contado en efectivo."];
        }

        $resumen = self::ctrResumenApertura($apertura["id"]);
        $esperado = $resumen["efectivo_esperado"];

        $ok = ModeloCaja::mdlCerrar(
            (int)$apertura["id"],
            round($contado, 2),
            limpiarTexto($observaciones, 255),
            $idUsuario,
            $esperado
        );

        if (!$ok) {
            return ["ok" => false, "msg" => "No se pudo cerrar la caja (puede que ya esté cerrada)."];
        }

        $diferencia = round($contado - $esperado, 2);
        auditar("CAJA_CERRAR", "caja_aperturas", $apertura["id"], [
            "esperado" => $esperado,
            "contado" => round($contado, 2),
            "diferencia" => $diferencia,
        ]);

        return [
            "ok" => true,
            "msg" => "Caja cerrada correctamente.",
            "cierre" => [
                "esperado" => $esperado,
                "contado" => round($contado, 2),
                "diferencia" => $diferencia,
            ],
        ];
    }

    /*---------------------------------------------
    INGRESO / EGRESO MANUAL
    ---------------------------------------------*/
    static public function ctrRegistrarMovimiento($datos, $idUsuario)
    {
        $tipo = strtoupper(trim($datos["tipo"] ?? ""));
        if (!in_array($tipo, ["INGRESO", "EGRESO"], true)) {
            return ["ok" => false, "msg" => "Tipo de movimiento no valido."];
        }

        $monto = soloNumero($datos["monto"] ?? 0, -1);
        if ($monto <= 0) {
            return ["ok" => false, "msg" => "El monto debe ser mayor a cero."];
        }
        if (round($monto, 2) > 999999) {
            return ["ok" => false, "msg" => "El monto es demasiado alto."];
        }

        $descripcion = limpiarTexto($datos["descripcion"] ?? "", 255);
        if (mb_strlen($descripcion) < 3) {
            return ["ok" => false, "msg" => "Describe el motivo del movimiento (minimo 3 caracteres)."];
        }

        $apertura = ModeloCaja::mdlAperturaAbierta();
        if (!$apertura) {
            return ["ok" => false, "msg" => "Debes abrir la caja antes de registrar movimientos."];
        }

        $idMetodo = (int)($datos["id_metodo_pago"] ?? 0);
        $esEfectivo = 1;
        if ($idMetodo > 0) {
            $metodo = null;
            foreach (ModeloCaja::mdlMetodosPago() as $m) {
                if ((int)$m["id"] === $idMetodo) {
                    $metodo = $m;
                    break;
                }
            }
            if (!$metodo) {
                return ["ok" => false, "msg" => "El metodo de pago seleccionado no existe o esta inactivo."];
            }
            $esEfectivo = (int)$metodo["es_efectivo"];
        }

        $resultado = ModeloCaja::mdlRegistrarMovimiento([
            "id_apertura" => (int)$apertura["id"],
            "tipo" => $tipo,
            "monto" => round($monto, 2),
            "id_metodo_pago" => $idMetodo > 0 ? $idMetodo : null,
            "es_efectivo" => $esEfectivo,
            "descripcion" => $descripcion,
            "id_venta" => null,
            "id_usuario" => $idUsuario,
        ]);

        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo registrar el movimiento."];
        }

        auditar("CAJA_MOVIMIENTO", "caja_movimientos", $resultado["id"], [
            "tipo" => $tipo,
            "monto" => round($monto, 2),
        ]);

        return [
            "ok" => true,
            "msg" => ($tipo === "INGRESO" ? "Ingreso registrado." : "Egreso registrado."),
            "id" => $resultado["id"],
        ];
    }

    /*---------------------------------------------
    LISTADOS
    ---------------------------------------------*/
    static public function ctrListarMovimientos($filtros = [])
    {
        return ModeloCaja::mdlListarMovimientos($filtros);
    }

    static public function ctrListarAperturas($filtros = [])
    {
        return ModeloCaja::mdlListarAperturas($filtros);
    }

    /*---------------------------------------------
    DETALLE DE UNA CAJA (apertura/cierre, resumen,
    control por metodo de pago y movimientos)
    ---------------------------------------------*/
    static public function ctrDetalleApertura($idApertura)
    {
        $apertura = ModeloCaja::mdlObtenerApertura((int)$idApertura);
        if (!$apertura) {
            return ["ok" => false, "msg" => "La caja indicada no existe."];
        }

        $resumen = self::ctrResumenApertura((int)$idApertura);
        $movimientos = ModeloCaja::mdlListarMovimientos([
            "id_apertura" => (int)$idApertura,
            "pagina" => 1,
            "porPagina" => 100,
        ]);

        return [
            "ok" => true,
            "apertura" => $apertura,
            "resumen" => $resumen,
            "movimientos" => $movimientos["datos"],
            "total_movimientos" => $movimientos["total"],
        ];
    }

    static public function ctrMetodosPago()
    {
        return ModeloCaja::mdlMetodosPago();
    }
}
