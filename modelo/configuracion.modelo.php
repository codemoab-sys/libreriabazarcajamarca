<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
CONFIGURACION DEL SISTEMA (tabla `configuracion`)

- Los valores con tipo SECRETO se guardan cifrados
  con APP_ENC_KEY y NUNCA se devuelven completos
  desde los metodos de consulta/visualizacion.
- Para usar el valor real en el servidor existe
  ModeloConfiguracion::mdlValorSecuro().
=============================================*/

class ModeloConfiguracion
{
    private static $cache = null;
    private static $prefijoCifrado = "enc:";

    /*---------------------------------------------
    CIFRADO / DESCIFRADO DE SECRETOS
    ---------------------------------------------*/

    static private function mdlCifrar($texto)
    {
        $clave = substr(hash('sha256', APP_ENC_KEY, true), 0, 32);
        $iv = random_bytes(16);
        $cifrado = openssl_encrypt($texto, 'AES-256-CBC', $clave, OPENSSL_RAW_DATA, $iv);
        return self::$prefijoCifrado . base64_encode($iv . $cifrado);
    }

    static private function mdlDescifrar($texto)
    {
        if (strpos($texto, self::$prefijoCifrado) !== 0) {
            return $texto;
        }
        $datos = base64_decode(substr($texto, strlen(self::$prefijoCifrado)));
        if ($datos === false || strlen($datos) <= 16) {
            return "";
        }
        $clave = substr(hash('sha256', APP_ENC_KEY, true), 0, 32);
        $iv = substr($datos, 0, 16);
        $cifrado = substr($datos, 16);
        $texto = openssl_decrypt($cifrado, 'AES-256-CBC', $clave, OPENSSL_RAW_DATA, $iv);
        return $texto === false ? "" : $texto;
    }

    /*---------------------------------------------
    CARGA
    ---------------------------------------------*/

    static private function mdlCargar()
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $stmt = Conexion::conectar()->prepare("SELECT clave, valor, grupo, tipo, editable FROM configuracion ORDER BY clave");
        $stmt->execute();
        self::$cache = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            self::$cache[$fila["clave"]] = $fila;
        }
        $stmt = null;
        return self::$cache;
    }

    static public function mdlLimpiarCache()
    {
        self::$cache = null;
    }

    /*---------------------------------------------
    LECTURA
    ---------------------------------------------*/

    static public function mdlObtener($clave, $defecto = "")
    {
        $datos = self::mdlCargar();
        if (!isset($datos[$clave])) {
            return $defecto;
        }
        $valor = $datos[$clave]["valor"];
        if ($datos[$clave]["tipo"] === "SECRETO") {
            return $valor;
        }
        return $valor === null || $valor === "" ? $defecto : $valor;
    }

    /* Valor real de un secreto, solo para uso interno del servidor. */
    static public function mdlValorSecuro($clave, $defecto = "")
    {
        $valor = self::mdlObtener($clave, "");
        if ($valor === "") {
            return $defecto;
        }
        return self::mdlDescifrar($valor);
    }

    /* Version enmascarada para mostrar en la interfaz. */
    static public function mdlValorEnmascarado($clave)
    {
        $real = self::mdlValorSecuro($clave, "");
        if ($real === "") {
            return "";
        }
        $longitud = strlen($real);
        $visibles = $longitud <= 4 ? "" : substr($real, -4);
        return str_repeat("*", max(4, $longitud - 4)) . $visibles;
    }

    static public function mdlObtenerGrupo($grupo, $enmascararSecretos = true)
    {
        $datos = self::mdlCargar();
        $salida = [];
        foreach ($datos as $clave => $fila) {
            if ($fila["grupo"] !== $grupo) {
                continue;
            }
            $valor = $fila["valor"];
            if ($fila["tipo"] === "SECRETO") {
                if ($enmascararSecretos) {
                    $valor = self::mdlValorEnmascarado($clave);
                } else {
                    $valor = self::mdlDescifrar((string)$valor);
                }
            }
            $salida[$clave] = [
                "valor" => $valor,
                "tipo" => $fila["tipo"],
                "editable" => (int)$fila["editable"],
            ];
        }
        return $salida;
    }

    static public function mdlTodos($enmascararSecretos = true)
    {
        $datos = self::mdlCargar();
        $salida = [];
        foreach ($datos as $clave => $fila) {
            $valor = $fila["valor"];
            if ($fila["tipo"] === "SECRETO") {
                $valor = $enmascararSecretos
                    ? self::mdlValorEnmascarado($clave)
                    : self::mdlDescifrar((string)$valor);
            }
            $salida[$clave] = [
                "valor" => $valor,
                "grupo" => $fila["grupo"],
                "tipo" => $fila["tipo"],
                "editable" => (int)$fila["editable"],
            ];
        }
        return $salida;
    }

    /*---------------------------------------------
    ESCRITURA
    ---------------------------------------------*/

    static public function mdlGuardar($clave, $valor, $tipo = null)
    {
        $clave = limpiarTexto($clave, 60);
        if ($clave === "") {
            return false;
        }

        $datos = self::mdlCargar();
        $tipoActual = $tipo ?? ($datos[$clave]["tipo"] ?? "TEXTO");
        $grupo = $datos[$clave]["grupo"] ?? "GENERAL";
        $editable = $datos[$clave]["editable"] ?? 1;

        if (isset($datos[$clave]) && !$editable) {
            return false;
        }

        /* Un secreto vacio no se guarda: conserva el valor actual. */
        if ($tipoActual === "SECRETO" && ($valor === "" || $valor === null)) {
            return true;
        }

        if ($tipoActual === "SECRETO") {
            /* No volver a cifrar un valor que ya viene enmascarado. */
            if (strpos((string)$valor, "****") !== false) {
                return true;
            }
            $valor = self::mdlCifrar((string)$valor);
        }

        $stmt = Conexion::conectar()->prepare(
            "INSERT INTO configuracion (clave, valor, grupo, tipo, editable)
             VALUES (:clave, :valor, :grupo, :tipo, :editable)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), tipo = VALUES(tipo)"
        );
        $stmt->bindParam(":clave", $clave, PDO::PARAM_STR);
        $stmt->bindParam(":valor", $valor, PDO::PARAM_STR);
        $stmt->bindParam(":grupo", $grupo, PDO::PARAM_STR);
        $stmt->bindParam(":tipo", $tipoActual, PDO::PARAM_STR);
        $stmt->bindParam(":editable", $editable, PDO::PARAM_INT);

        $resultado = $stmt->execute();
        $stmt = null;
        self::mdlLimpiarCache();
        return $resultado;
    }

    static public function mdlGuardarGrupo($grupo, $valores)
    {
        $datos = self::mdlCargar();
        $resultado = true;
        foreach ($valores as $clave => $valor) {
            if (!isset($datos[$clave]) || $datos[$clave]["grupo"] !== $grupo) {
                continue;
            }
            if (!$datos[$clave]["editable"]) {
                continue;
            }
            if (!self::mdlGuardar($clave, $valor, $datos[$clave]["tipo"])) {
                $resultado = false;
            }
        }
        return $resultado;
    }
}
