<?php

require_once __DIR__ . "/conexion.php";

/*=============================================
METODOS DE PAGO (administrables sin tocar codigo)

Tabla `metodos_pago`:
  id, nombre, codigo (unico), tipo, es_efectivo, permite_cambio, activo, orden

- `tipo` define la naturaleza del medio de pago.
- `es_efectivo` se deriva del tipo: solo EFECTIVO incrementa el efectivo
  fisico de la caja. Se materializa en cada movimiento historico para que
  el arqueo no dependa de cambios posteriores en el catalogo.
- `permite_cambio` indica que el metodo admite recibir un importe mayor al
  total de la venta (porque se devuelve cambio en efectivo).
=============================================*/

class ModeloMetodosPago
{
    const TIPOS = [
        "EFECTIVO" => "Efectivo",
        "DIGITAL" => "Digital (Yape, Plin, billeteras)",
        "TARJETA" => "Tarjeta",
        "TRANSFERENCIA" => "Transferencia bancaria",
    ];

    /*---------------------------------------------
    LECTURA
    ---------------------------------------------*/
    static public function mdlListar($soloActivos = false)
    {
        $sql = "SELECT * FROM metodos_pago";
        if ($soloActivos) {
            $sql .= " WHERE activo = 1";
        }
        $sql .= " ORDER BY orden ASC, id ASC";
        $stmt = Conexion::conectar()->query($sql);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stmt = null;
        return $filas;
    }

    static public function mdlObtener($id)
    {
        $stmt = Conexion::conectar()->prepare("SELECT * FROM metodos_pago WHERE id = :id LIMIT 1");
        $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    static public function mdlObtenerPorCodigo($codigo)
    {
        $stmt = Conexion::conectar()->prepare("SELECT * FROM metodos_pago WHERE codigo = :codigo LIMIT 1");
        $stmt->bindValue(":codigo", $codigo, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt = null;
        return $fila ?: null;
    }

    /*---------------------------------------------
    ESCRITURA
    ---------------------------------------------*/
    static public function mdlCrear($datos)
    {
        try {
            $stmt = Conexion::conectar()->prepare(
                "INSERT INTO metodos_pago (nombre, codigo, tipo, es_efectivo, permite_cambio, activo, orden)
                 VALUES (:nombre, :codigo, :tipo, :es_efectivo, :permite_cambio, :activo, :orden)"
            );
            $stmt->bindValue(":nombre", $datos["nombre"], PDO::PARAM_STR);
            $stmt->bindValue(":codigo", $datos["codigo"], PDO::PARAM_STR);
            $stmt->bindValue(":tipo", $datos["tipo"], PDO::PARAM_STR);
            $stmt->bindValue(":es_efectivo", (int)$datos["es_efectivo"], PDO::PARAM_INT);
            $stmt->bindValue(":permite_cambio", (int)$datos["permite_cambio"], PDO::PARAM_INT);
            $stmt->bindValue(":activo", (int)$datos["activo"], PDO::PARAM_INT);
            $stmt->bindValue(":orden", (int)$datos["orden"], PDO::PARAM_INT);
            $ok = $stmt->execute();
            $id = $ok ? (int)Conexion::conectar()->lastInsertId() : 0;
            $stmt = null;
            return ["ok" => $ok, "id" => $id];
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), "uk_metodos_pago_codigo") !== false) {
                return ["ok" => false, "msg" => "Ya existe un metodo de pago con ese codigo."];
            }
            error_log("MetodosPago mdlCrear: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo crear el metodo de pago."];
        }
    }

    static public function mdlEditar($id, $datos)
    {
        try {
            $stmt = Conexion::conectar()->prepare(
                "UPDATE metodos_pago SET
                    nombre = :nombre, tipo = :tipo, es_efectivo = :es_efectivo,
                    permite_cambio = :permite_cambio, activo = :activo, orden = :orden
                 WHERE id = :id"
            );
            $stmt->bindValue(":nombre", $datos["nombre"], PDO::PARAM_STR);
            $stmt->bindValue(":tipo", $datos["tipo"], PDO::PARAM_STR);
            $stmt->bindValue(":es_efectivo", (int)$datos["es_efectivo"], PDO::PARAM_INT);
            $stmt->bindValue(":permite_cambio", (int)$datos["permite_cambio"], PDO::PARAM_INT);
            $stmt->bindValue(":activo", (int)$datos["activo"], PDO::PARAM_INT);
            $stmt->bindValue(":orden", (int)$datos["orden"], PDO::PARAM_INT);
            $stmt->bindValue(":id", (int)$id, PDO::PARAM_INT);
            $ok = $stmt->execute();
            $stmt = null;
            return ["ok" => $ok];
        } catch (PDOException $e) {
            error_log("MetodosPago mdlEditar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo actualizar el metodo de pago."];
        }
    }

    /*---------------------------------------------
    USO DEL METODO (no se elimina si ya se uso)
    ---------------------------------------------*/
    static public function mdlMovimientos($id)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT
                (SELECT COUNT(*) FROM venta_pagos WHERE id_metodo_pago = :m1) AS ventas,
                (SELECT COUNT(*) FROM caja_movimientos WHERE id_metodo_pago = :m2) AS caja"
        );
        $stmt->bindValue(":m1", (int)$id, PDO::PARAM_INT);
        $stmt->bindValue(":m2", (int)$id, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC) ?: ["ventas" => 0, "caja" => 0];
        $stmt = null;
        return (int)$fila["ventas"] + (int)$fila["caja"];
    }

    /*---------------------------------------------
    AYUDAS
    ---------------------------------------------*/

    /* Numero de metodos de efectivo activos. */
    static public function mdlEfectivosActivos($excluirId = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT COUNT(*) FROM metodos_pago
             WHERE es_efectivo = 1 AND activo = 1 AND id <> :id"
        );
        $stmt->bindValue(":id", (int)$excluirId, PDO::PARAM_INT);
        $stmt->execute();
        $total = (int)$stmt->fetchColumn();
        $stmt = null;
        return $total;
    }

    /* Lista de codigos existentes (para validar duplicados en el servidor). */
    static public function mdlCodigoExiste($codigo, $excluirId = 0)
    {
        $stmt = Conexion::conectar()->prepare(
            "SELECT id FROM metodos_pago WHERE codigo = :codigo AND id <> :id LIMIT 1"
        );
        $stmt->bindValue(":codigo", $codigo, PDO::PARAM_STR);
        $stmt->bindValue(":id", (int)$excluirId, PDO::PARAM_INT);
        $stmt->execute();
        $existe = (bool)$stmt->fetchColumn();
        $stmt = null;
        return $existe;
    }
}
