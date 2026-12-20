<?php

require_once __DIR__ . "/../modelo/proveedores.modelo.php";

/*=============================================
CONTROLADOR DE PROVEEDORES
=============================================*/

class ControladorProveedores
{
    const TIPOS = [
        "6" => "RUC",
        "1" => "DNI",
        "00" => "Documentos diversos",
    ];

    static private function ctrValidar($d)
    {
        $errores = [];

        $tipo = (string)($d["tipo_documento"] ?? "6");
        if (!array_key_exists($tipo, self::TIPOS)) {
            $errores["tipo_documento"] = "Tipo de documento no admitido.";
        }

        $numero = preg_replace('/\s+/', '', limpiarTexto($d["numero_documento"] ?? "", 15));

        if ($tipo === "6") {
            if (!preg_match('/^\d{11}$/', $numero)) {
                $errores["numero_documento"] = "El RUC debe tener 11 digitos.";
            }
        } elseif ($tipo === "1") {
            if (!preg_match('/^\d{8}$/', $numero)) {
                $errores["numero_documento"] = "El DNI debe tener 8 digitos.";
            }
        } elseif ($tipo === "00") {
            if ($numero === "") {
                $errores["numero_documento"] = "Ingresa el numero de documento.";
            }
        }

        $razonSocial = strtoupper(limpiarTexto($d["razon_social"] ?? "", 120));
        if (mb_strlen($razonSocial) < 3) {
            $errores["razon_social"] = "La razón social es obligatoria (minimo 3 caracteres).";
        }

        $email = limpiarTexto($d["email"] ?? "", 100);
        if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errores["email"] = "El correo electronico no es valido.";
        }

        $telefono = limpiarTexto($d["telefono"] ?? "", 20);
        if ($telefono !== "" && !preg_match('/^[0-9+\-\s]{5,20}$/', $telefono)) {
            $errores["telefono"] = "El telefono solo puede contener digitos, mas, guiones o espacios.";
        }

        $estado = (int)($d["estado"] ?? 1) === 0 ? 0 : 1;

        if (!isset($errores["numero_documento"])) {
            $existe = ModeloProveedores::mdlObtenerPorDocumento($numero, (int)($d["id"] ?? 0));
            if ($existe) {
                $errores["numero_documento"] = "Ya existe un proveedor con ese numero de documento.";
            }
        }

        return [
            "errores" => $errores,
            "datos" => [
                "id" => (int)($d["id"] ?? 0),
                "razon_social" => $razonSocial,
                "nombre_comercial" => strtoupper(limpiarTexto($d["nombre_comercial"] ?? "", 120)),
                "tipo_documento" => $tipo,
                "numero_documento" => $numero,
                "direccion" => strtoupper(limpiarTexto($d["direccion"] ?? "", 150)),
                "email" => $email,
                "telefono" => $telefono,
                "contacto" => strtoupper(limpiarTexto($d["contacto"] ?? "", 80)),
                "observaciones" => limpiarTexto($d["observaciones"] ?? "", 255),
                "estado" => $estado,
            ],
        ];
    }

    static public function ctrListar($filtros = [])
    {
        return ModeloProveedores::mdlListar($filtros);
    }

    static public function ctrObtener($id)
    {
        $proveedor = ModeloProveedores::mdlObtener((int)$id);
        if (!$proveedor) {
            return ["ok" => false, "msg" => "Proveedor no encontrado."];
        }
        return ["ok" => true, "proveedor" => $proveedor];
    }

    static public function ctrBuscar($busqueda, $limite = 20)
    {
        return ModeloProveedores::mdlBuscar($busqueda, $limite);
    }

    static public function ctrResumen()
    {
        return ModeloProveedores::mdlResumen();
    }

    static public function ctrCrear($datos)
    {
        $validacion = self::ctrValidar($datos);
        if ($validacion["errores"]) {
            return ["ok" => false, "msg" => "Revisa los campos marcados.", "errores" => $validacion["errores"]];
        }

        $nuevo = $validacion["datos"];
        unset($nuevo["id"]);

        try {
            $id = ModeloProveedores::mdlCrear($nuevo);
            if (!$id) {
                return ["ok" => false, "msg" => "No se pudo registrar el proveedor."];
            }
            auditar("PROVEEDOR_CREAR", "proveedores", $id, ["numero" => $nuevo["numero_documento"], "razon" => $nuevo["razon_social"]]);
            return ["ok" => true, "msg" => "Proveedor registrado correctamente.", "id" => $id];
        } catch (Exception $e) {
            error_log("Proveedores ctrCrear: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo registrar el proveedor."];
        }
    }

    static public function ctrEditar($datos)
    {
        $id = (int)($datos["id"] ?? 0);
        if (!ModeloProveedores::mdlObtener($id)) {
            return ["ok" => false, "msg" => "Proveedor no encontrado."];
        }

        $validacion = self::ctrValidar($datos);
        if ($validacion["errores"]) {
            return ["ok" => false, "msg" => "Revisa los campos marcados.", "errores" => $validacion["errores"]];
        }

        try {
            if (!ModeloProveedores::mdlEditar($validacion["datos"])) {
                return ["ok" => false, "msg" => "No se pudo actualizar el proveedor."];
            }
            auditar("PROVEEDOR_EDITAR", "proveedores", $id, ["numero" => $validacion["datos"]["numero_documento"]]);
            return ["ok" => true, "msg" => "Proveedor actualizado correctamente."];
        } catch (Exception $e) {
            error_log("Proveedores ctrEditar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo actualizar el proveedor."];
        }
    }

    static public function ctrCambiarEstado($id, $estado)
    {
        $id = (int)$id;
        $proveedor = ModeloProveedores::mdlObtener($id);
        if (!$proveedor) {
            return ["ok" => false, "msg" => "Proveedor no encontrado."];
        }

        $estado = (int)$estado === 1 ? 1 : 0;
        if ($estado === 0 && ModeloProveedores::mdlTieneCompras($id)) {
            return ["ok" => false, "msg" => "No se puede desactivar: el proveedor tiene compras registradas."];
        }

        if (!ModeloProveedores::mdlCambiarEstado($id, $estado)) {
            return ["ok" => false, "msg" => "No se pudo cambiar el estado."];
        }
        auditar("PROVEEDOR_ESTADO", "proveedores", $id, ["estado" => $estado]);
        return ["ok" => true, "msg" => $estado ? "Proveedor activado." : "Proveedor desactivado."];
    }
}
