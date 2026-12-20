<?php

require_once __DIR__ . "/../modelo/importar_productos.modelo.php";

/*=============================================
CONTROLADOR DE IMPORTACION MASIVA DE PRODUCTOS
=============================================*/

class ControladorImportarProductos
{
    const ROLES = ["SuperAdministrador", "Administrador", "Almacen"];

    /*---------------------------------------------
    PASO 1: SUBIR Y VALIDAR EL ARCHIVO
    El resultado se guarda en la sesion para el paso 2.
    ---------------------------------------------*/
    static public function ctrAnalizar($archivo)
    {
        if (!isset($archivo["tmp_name"]) || $archivo["error"] !== UPLOAD_ERR_OK) {
            $mensaje = "No se pudo subir el archivo.";
            if (isset($archivo["error"]) && $archivo["error"] === UPLOAD_ERR_INI_SIZE) {
                $mensaje = "El archivo supera el tamaño maximo permitido por el servidor.";
            }
            return ["ok" => false, "msg" => $mensaje];
        }

        if ((int)($archivo["size"] ?? 0) > 5 * 1024 * 1024) {
            return ["ok" => false, "msg" => "El archivo no debe superar 5 MB."];
        }

        /* Frontera de seguridad: el archivo debe provenir de una subida real */
        if (!isset($archivo["tmp_name"]) || !is_uploaded_file($archivo["tmp_name"])) {
            return ["ok" => false, "msg" => "El archivo no se recibio correctamente."];
        }

        $lectura = ModeloImportarProductos::mdlLeerArchivo(
            $archivo["tmp_name"],
            $archivo["name"] ?? ""
        );
        if (!$lectura["ok"]) {
            return $lectura;
        }

        $validacion = ModeloImportarProductos::mdlValidar($lectura["filas"]);

        /* Se guardan solo las filas validas: las que se insertaran. */
        $_SESSION["importar_productos"] = $validacion["validas"];
        $_SESSION["importar_productos_visto"] = time();

        return [
            "ok" => true,
            "total_filas" => count($lectura["filas"]),
            "validas" => count($validacion["validas"]),
            "errores" => $validacion["errores"],
            "muestra" => array_slice($validacion["validas"], 0, 20),
            "msg" => "Archivo analizado. Revisa la previsualizacion y confirma la importacion.",
        ];
    }

    /*---------------------------------------------
    PASO 2: CONFIRMAR LA IMPORTACION
    ---------------------------------------------*/
    static public function ctrImportar()
    {
        $filas = $_SESSION["importar_productos"] ?? [];
        if (!is_array($filas) || !count($filas)) {
            return ["ok" => false, "msg" => "No hay nada importado: sube y analiza un archivo primero."];
        }

        $resultado = ModeloImportarProductos::mdlInsertar($filas);
        if (!$resultado["ok"]) {
            return $resultado;
        }

        unset($_SESSION["importar_productos"], $_SESSION["importar_productos_visto"]);

        auditar("PRODUCTOS_IMPORTAR", "productos", null, [
            "insertadas" => $resultado["insertadas"],
            "omitidas" => $resultado["omitidas"],
        ]);

        return $resultado;
    }

    /*---------------------------------------------
    PLANTILLA CSV DE EJEMPLO
    ---------------------------------------------*/
    static public function ctrPlantilla()
    {
        $encabezado = implode(";", ModeloImportarProductos::ENCABEZADOS);
        $ejemplo = implode(";", [
            "P00001", "Leche entera 1 L", "3.20", "4.00", "24", "5",
            "LACTEOS", "7750113000012", "NIU", "Gloria", "1", "10000001",
            "Leche larga vida",
        ]);

        return "codigo;nombre;precio_compra;precio_venta;stock;stock_minimo;categoria;"
            . "codigo_barras;unidad_medida;marca;tipo_igv;codigo_producto_sunat;descripcion\n"
            . $ejemplo . "\n";
    }
}
