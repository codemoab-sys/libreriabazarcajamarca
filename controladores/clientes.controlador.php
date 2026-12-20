<?php

require_once __DIR__ . "/../modelo/clientes.modelo.php";

/*=============================================
CONTROLADOR DE CLIENTES
=============================================*/

class ControladorClientes
{
    /* Tipos de documento admitidos.
       Codigos SUNAT / NubeFact:
         6 = RUC, 1 = DNI, - = VARIOS (consumidor final),
         4 = Carnet de extranjeria, 7 = Pasaporte,
         A = Cedula diplomatica de identidad.
       No se admiten codigos que SUNAT no reconoce (SUNAT rechazaria
       el comprobante electronico). */
    const TIPOS = [
        "-" => "Sin documento (consumidor final)",
        "1" => "DNI",
        "4" => "Carné de extranjería",
        "6" => "RUC",
        "7" => "Pasaporte",
        "A" => "Cédula diplomática de identidad",
    ];

    static private function ctrValidar($d, $esEdicion = false)
    {
        $errores = [];

        $tipo = (string)($d["tipo_documento"] ?? "-");
        if (!array_key_exists($tipo, self::TIPOS)) {
            $errores["tipo_documento"] = "Tipo de documento no admitido.";
        }

        $numero = limpiarTexto($d["numero_documento"] ?? "", 15);
        $numero = preg_replace('/\s+/', '', $numero);

        if ($tipo === "1") {                       /* DNI */
            if (!preg_match('/^\d{8}$/', $numero)) {
                $errores["numero_documento"] = "El DNI debe tener 8 digitos.";
            }
        } elseif ($tipo === "6") {                 /* RUC */
            if (!preg_match('/^\d{11}$/', $numero)) {
                $errores["numero_documento"] = "El RUC debe tener 11 digitos.";
            }
        } elseif ($tipo === "4") {                 /* Carné extranjería */
            if (!preg_match('/^[A-Za-z0-9\-\s]{6,15}$/', $numero) || $numero === "") {
                $errores["numero_documento"] = "Numero de documento invalido.";
            }
        } elseif ($tipo === "7" || $tipo === "A") { /* Pasaporte / Cedula diplomatica */
            if (!preg_match('/^[A-Za-z0-9]{6,15}$/', $numero) || $numero === "") {
                $errores["numero_documento"] = "El numero de documento debe tener entre 6 y 15 "
                    . "caracteres alfanumericos.";
            }
        } elseif ($tipo === "-") {
            $numero = "00000000";
        }

        $nombre = strtoupper(limpiarTexto($d["nombre"] ?? "", 100));
        if (mb_strlen($nombre) < 2) {
            $errores["nombre"] = "El nombre es obligatorio (minimo 2 caracteres).";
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

        /* Unicidad del numero de documento */
        if (!isset($errores["numero_documento"])) {
            $existe = ModeloClientes::mdlObtenerPorDocumento($numero, (int)($d["id"] ?? 0));
            if ($existe) {
                $errores["numero_documento"] = "Ya existe un cliente con ese numero de documento.";
            }
        }

        return [
            "errores" => $errores,
            "datos" => [
                "id" => (int)($d["id"] ?? 0),
                "tipo_documento" => $tipo,
                "numero_documento" => $numero,
                "nombre" => $nombre,
                "direccion" => strtoupper(limpiarTexto($d["direccion"] ?? "", 150)),
                "email" => $email,
                "telefono" => $telefono,
                "ubigeo" => preg_replace('/\D+/', '', limpiarTexto($d["ubigeo"] ?? "", 6)),
                "observaciones" => limpiarTexto($d["observaciones"] ?? "", 255),
                "estado" => $estado,
            ],
        ];
    }

    static public function ctrListar($filtros = [])
    {
        return ModeloClientes::mdlListar($filtros);
    }

    static public function ctrObtener($id)
    {
        $cliente = ModeloClientes::mdlObtener((int)$id);
        if (!$cliente) {
            return ["ok" => false, "msg" => "Cliente no encontrado."];
        }
        return ["ok" => true, "cliente" => $cliente];
    }

    static public function ctrBuscarPOS($busqueda, $limite = 20)
    {
        return ModeloClientes::mdlBuscarPOS($busqueda, $limite);
    }

    static public function ctrResumen()
    {
        return ModeloClientes::mdlResumen();
    }

    static public function ctrCrear($datos)
    {
        $validacion = self::ctrValidar($datos, false);
        if ($validacion["errores"]) {
            return ["ok" => false, "msg" => "Revisa los campos marcados.", "errores" => $validacion["errores"]];
        }

        $nuevo = $validacion["datos"];
        unset($nuevo["id"]);

        try {
            $id = ModeloClientes::mdlCrear($nuevo);
            if (!$id) {
                return ["ok" => false, "msg" => "No se pudo registrar el cliente."];
            }
            auditar("CLIENTE_CREAR", "clientes", $id, ["numero" => $nuevo["numero_documento"], "nombre" => $nuevo["nombre"]]);
            return ["ok" => true, "msg" => "Cliente registrado correctamente.", "id" => $id];
        } catch (Exception $e) {
            error_log("Clientes ctrCrear: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo registrar el cliente."];
        }
    }

    static public function ctrEditar($datos)
    {
        $id = (int)($datos["id"] ?? 0);
        $actual = ModeloClientes::mdlObtener($id);
        if (!$actual) {
            return ["ok" => false, "msg" => "Cliente no encontrado."];
        }

        $validacion = self::ctrValidar($datos, true);
        if ($validacion["errores"]) {
            return ["ok" => false, "msg" => "Revisa los campos marcados.", "errores" => $validacion["errores"]];
        }

        try {
            if (!ModeloClientes::mdlEditar($validacion["datos"])) {
                return ["ok" => false, "msg" => "No se pudo actualizar el cliente."];
            }
            auditar("CLIENTE_EDITAR", "clientes", $id, ["numero" => $validacion["datos"]["numero_documento"]]);
            return ["ok" => true, "msg" => "Cliente actualizado correctamente."];
        } catch (Exception $e) {
            error_log("Clientes ctrEditar: " . $e->getMessage());
            return ["ok" => false, "msg" => "No se pudo actualizar el cliente."];
        }
    }

    static public function ctrCambiarEstado($id, $estado)
    {
        $id = (int)$id;
        $cliente = ModeloClientes::mdlObtener($id);
        if (!$cliente) {
            return ["ok" => false, "msg" => "Cliente no encontrado."];
        }

        $estado = (int)$estado === 1 ? 1 : 0;

        /* El cliente generico (CLIENTE VARIOS) es consumidor final: no se desactiva */
        if ($estado === 0 && $cliente["tipo_documento"] === "-") {
            return ["ok" => false, "msg" => "No se puede desactivar el cliente generico de consumo final."];
        }

        if (!ModeloClientes::mdlCambiarEstado($id, $estado)) {
            return ["ok" => false, "msg" => "No se pudo cambiar el estado."];
        }
        auditar("CLIENTE_ESTADO", "clientes", $id, ["estado" => $estado]);
        return ["ok" => true, "msg" => $estado ? "Cliente activado." : "Cliente desactivado."];
    }
}
