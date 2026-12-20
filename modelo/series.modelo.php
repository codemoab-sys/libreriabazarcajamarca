<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
SERIES Y CORRELATIVOS (tabla `series`)

Asignacion transaccional de numeros correlativos.
La numeracion de TICKET es independiente de la de
FACTURA/BOLETA (NubeFact), tal como exige el manual.
=============================================*/

class ModeloSeries
{
    static public function mdlSerie($tipo)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT serie, ultimo_numero FROM series WHERE tipo = :tipo ORDER BY id ASC LIMIT 1"
        );
        $stmt->bindParam(":tipo", $tipo, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /*=============================================
    RESERVA EL SIGUIENTE NUMERO DE forma atomicas
    (SELECT ... FOR UPDATE + UPDATE en la misma transaccion)
    Devuelve: ["serie" => "F001", "numero" => 12]
    =============================================*/
    static public function mdlReservar($tipo)
    {
        $db = Conexion::conectar();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare(
                "SELECT id, serie, ultimo_numero FROM series
                 WHERE tipo = :tipo ORDER BY id ASC LIMIT 1 FOR UPDATE"
            );
            $stmt->bindValue(":tipo", $tipo, PDO::PARAM_STR);
            $stmt->execute();
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt = null;

            if (!$fila) {
                throw new Exception("No existe una serie configurada para el tipo " . $tipo);
            }

            $numero = (int)$fila["ultimo_numero"] + 1;

            $upd = $db->prepare("UPDATE series SET ultimo_numero = :numero WHERE id = :id");
            $upd->bindParam(":numero", $numero, PDO::PARAM_INT);
            $upd->bindParam(":id", $fila["id"], PDO::PARAM_INT);
            $upd->execute();
            $upd = null;

            $db->commit();

            return ["serie" => $fila["serie"], "numero" => $numero];
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /* Actualiza serie y correlativo desde Configuracion (transaccional). */
    static public function mdlActualizarSeries($lista)
    {
        $db = Conexion::conectar();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("UPDATE series SET serie = :serie, ultimo_numero = :numero WHERE tipo = :tipo");
            foreach ($lista as $fila) {
                $stmt->execute([
                    ":serie" => $fila["serie"],
                    ":numero" => $fila["numero"],
                    ":tipo" => $fila["tipo"],
                ]);
            }
            $stmt = null;
            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            return false;
        }
    }

    /*=============================================
    COMPROBANTE DE VENTA ASOCIADO A NUBEFACT
    Devuelve tipo_comprobante (1 factura / 2 boleta)
    =============================================*/
    static public function mdlTipoComprobante($tipo)
    {
        $mapa = [
            "FACTURA" => 1,
            "BOLETA" => 2,
            "NOTA_CREDITO_FACTURA" => 3,
            "NOTA_CREDITO_BOLETA" => 3,
            "NOTA_DEBITO_FACTURA" => 4,
            "NOTA_DEBITO_BOLETA" => 4,
        ];
        return $mapa[$tipo] ?? 2;
    }

    static public function mdlNombreComprobante($tipo)
    {
        $mapa = [
            "FACTURA" => "FACTURA",
            "BOLETA" => "BOLETA",
            "NOTA_CREDITO_FACTURA" => "NOTA DE CREDITO",
            "NOTA_CREDITO_BOLETA" => "NOTA DE CREDITO",
            "NOTA_DEBITO_FACTURA" => "NOTA DE DEBITO",
            "NOTA_DEBITO_BOLETA" => "NOTA DE DEBITO",
        ];
        return $mapa[$tipo] ?? "BOLETA";
    }
}
