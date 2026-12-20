<?php

require_once __DIR__ . "/../modelo/metodos_pago.modelo.php";

/*=============================================
CONTROLADOR DE METODOS DE PAGO
=============================================*/

class ControladorMetodosPago
{
    const ROLES_GESTION = ["SuperAdministrador"];

    /*---------------------------------------------
    LISTADOS
    ---------------------------------------------*/
    static public function ctrListar($soloActivos = false)
    {
        $metodos = ModeloMetodosPago::mdlListar($soloActivos);

        foreach ($metodos as $i => $metodo) {
            $metodos[$i]["uso"] = (int)ModeloMetodosPago::mdlMovimientos((int)$metodo["id"]);
            $metodos[$i]["tipo_nombre"] = ModeloMetodosPago::TIPOS[$metodo["tipo"]] ?? $metodo["tipo"];
        }

        return $metodos;
    }

    static public function ctrObtener($id)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Metodo de pago no valido."];
        }
        $metodo = ModeloMetodosPago::mdlObtener($id);
        if (!$metodo) {
            return ["ok" => false, "msg" => "El metodo de pago solicitado no existe."];
        }
        return ["ok" => true, "metodo" => $metodo];
    }

    static public function ctrTipos()
    {
        return ModeloMetodosPago::TIPOS;
    }

    /*---------------------------------------------
    CREAR
    ---------------------------------------------*/
    static public function ctrCrear($datos)
    {
        $validacion = self::ctrValidar($datos, 0);
        if (!$validacion["ok"]) {
            return $validacion;
        }

        $resultado = ModeloMetodosPago::mdlCrear($validacion["metodo"]);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo crear el metodo de pago.",
                    "errores" => []];
        }

        auditar("METODO_PAGO_CREAR", "metodos_pago", (int)$resultado["id"], [
            "codigo" => $validacion["metodo"]["codigo"],
            "tipo" => $validacion["metodo"]["tipo"],
        ]);

        return [
            "ok" => true,
            "id" => (int)$resultado["id"],
            "msg" => "Metodo de pago creado correctamente.",
        ];
    }

    /*---------------------------------------------
    EDITAR
    ---------------------------------------------*/
    static public function ctrEditar($id, $datos)
    {
        $id = (int)$id;
        if ($id <= 0) {
            return ["ok" => false, "msg" => "Metodo de pago no valido."];
        }

        $actual = ModeloMetodosPago::mdlObtener($id);
        if (!$actual) {
            return ["ok" => false, "msg" => "El metodo de pago solicitado no existe."];
        }

        /* El codigo no se edita: si no viene en el formulario se conserva. */
        if (!isset($datos["codigo"]) || trim((string)$datos["codigo"]) === "") {
            $datos["codigo"] = $actual["codigo"];
        }

        $validacion = self::ctrValidar($datos, $id);
        if (!$validacion["ok"]) {
            return $validacion;
        }

        /* No se puede dejar el sistema sin metodo de efectivo activo. */
        $nuevoEfectivo = (int)$validacion["metodo"]["es_efectivo"];
        $nuevoActivo = (int)$validacion["metodo"]["activo"];
        if ($actual["es_efectivo"] == 1 && ($nuevoEfectivo === 0 || $nuevoActivo === 0)) {
            if (ModeloMetodosPago::mdlEfectivosActivos($id) === 0) {
                return ["ok" => false, "msg" => "Debe existir al menos un metodo de efectivo activo."];
            }
        }

        $resultado = ModeloMetodosPago::mdlEditar($id, $validacion["metodo"]);
        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => $resultado["msg"] ?? "No se pudo actualizar el metodo de pago.",
                    "errores" => []];
        }

        auditar("METODO_PAGO_EDITAR", "metodos_pago", $id, [
            "codigo" => $actual["codigo"],
            "tipo" => $validacion["metodo"]["tipo"],
        ]);

        return ["ok" => true, "id" => $id, "msg" => "Metodo de pago actualizado correctamente."];
    }

    /*---------------------------------------------
    ACTIVAR / DESACTIVAR
    ---------------------------------------------*/
    static public function ctrCambiarEstado($id, $estado)
    {
        $id = (int)$id;
        $estado = (int)$estado === 1 ? 1 : 0;

        $metodo = ModeloMetodosPago::mdlObtener($id);
        if (!$metodo) {
            return ["ok" => false, "msg" => "El metodo de pago solicitado no existe."];
        }

        if ($estado === 0 && (int)$metodo["es_efectivo"] === 1) {
            if (ModeloMetodosPago::mdlEfectivosActivos($id) === 0) {
                return ["ok" => false, "msg" => "Debe existir al menos un metodo de efectivo activo."];
            }
        }

        $resultado = ModeloMetodosPago::mdlEditar($id, [
            "nombre" => $metodo["nombre"],
            "tipo" => $metodo["tipo"],
            "es_efectivo" => (int)$metodo["es_efectivo"],
            "permite_cambio" => (int)$metodo["permite_cambio"],
            "activo" => $estado,
            "orden" => (int)$metodo["orden"],
        ]);

        if (!$resultado["ok"]) {
            return ["ok" => false, "msg" => "No se pudo actualizar el metodo de pago."];
        }

        auditar("METODO_PAGO_ESTADO", "metodos_pago", $id, [
            "codigo" => $metodo["codigo"],
            "estado" => $estado,
        ]);

        return [
            "ok" => true,
            "id" => $id,
            "msg" => $estado === 1 ? "Metodo de pago activado." : "Metodo de pago desactivado.",
        ];
    }

    /*---------------------------------------------
    VALIDACION (servidor)
    ---------------------------------------------*/
    static private function ctrValidar($datos, $idExcluir = 0)
    {
        $errores = [];

        $nombre = limpiarTexto($datos["nombre"] ?? "", 50);
        if (mb_strlen($nombre) < 2) {
            $errores["nombre"] = "El nombre debe tener al menos 2 caracteres.";
        }

        $codigo = strtoupper(limpiarTexto($datos["codigo"] ?? "", 20));
        $codigo = preg_replace('/[^A-Z0-9_]/', '', $codigo);
        if ($codigo === "" || mb_strlen($codigo) < 2) {
            $errores["codigo"] = "El codigo debe tener al menos 2 caracteres (letras, numeros o guion bajo).";
        } elseif (ModeloMetodosPago::mdlCodigoExiste($codigo, $idExcluir)) {
            $errores["codigo"] = "Ya existe un metodo de pago con ese codigo.";
        }

        $tipo = strtoupper(trim((string)($datos["tipo"] ?? "")));
        if (!array_key_exists($tipo, ModeloMetodosPago::TIPOS)) {
            $errores["tipo"] = "Tipo de metodo de pago no valido.";
        }

        /* El efectivo fisico de la caja depende solo del tipo. */
        $esEfectivo = ($tipo === "EFECTIVO") ? 1 : 0;
        $permiteCambio = (int)($datos["permite_cambio"] ?? 0) === 1 ? 1 : 0;
        $activo = (int)($datos["activo"] ?? 1) === 0 ? 0 : 1;
        $orden = (int)($datos["orden"] ?? 0);
        if ($orden < 0 || $orden > 999) {
            $orden = 0;
        }

        if ($errores) {
            return ["ok" => false, "msg" => "Revisa los datos del metodo de pago.", "errores" => $errores];
        }

        return [
            "ok" => true,
            "errores" => [],
            "metodo" => [
                "nombre" => $nombre,
                "codigo" => $codigo,
                "tipo" => $tipo,
                "es_efectivo" => $esEfectivo,
                "permite_cambio" => $permiteCambio,
                "activo" => $activo,
                "orden" => $orden,
            ],
        ];
    }
}
