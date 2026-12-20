<?php

require_once __DIR__ . "/../modelo/categorias.modelo.php";

/*=============================================
CONTROLADOR DE CATEGORIAS
=============================================*/

class ControladorCategorias
{
    static public function ctrListar($soloActivas = false, $busqueda = "")
    {
        return ModeloCategorias::mdlListar($soloActivas, $busqueda);
    }

    static public function ctrObtener($id)
    {
        $categoria = ModeloCategorias::mdlObtener((int)$id);
        if (!$categoria) {
            return ["ok" => false, "msg" => "Categoria no encontrada."];
        }
        return ["ok" => true, "categoria" => $categoria];
    }

    static public function ctrCrear($datos)
    {
        $nombre = strtoupper(limpiarTexto($datos["nombre"] ?? "", 80));
        if (mb_strlen($nombre) < 3) {
            return ["ok" => false, "msg" => "El nombre debe tener al menos 3 caracteres.", "errores" => ["nombre" => "Minimo 3 caracteres."]];
        }
        if (ModeloCategorias::mdlExiste($nombre)) {
            return ["ok" => false, "msg" => "Ya existe una categoria con ese nombre.", "errores" => ["nombre" => "Categoria duplicada."]];
        }

        $id = ModeloCategorias::mdlCrear($nombre);
        if (!$id) {
            return ["ok" => false, "msg" => "No se pudo crear la categoria."];
        }
        auditar("CATEGORIA_CREAR", "categorias", $id, ["nombre" => $nombre]);
        return ["ok" => true, "msg" => "Categoria creada correctamente.", "id" => $id];
    }

    static public function ctrEditar($datos)
    {
        $id = (int)($datos["id"] ?? 0);
        $actual = ModeloCategorias::mdlObtener($id);
        if (!$actual) {
            return ["ok" => false, "msg" => "Categoria no encontrada."];
        }

        $nombre = strtoupper(limpiarTexto($datos["nombre"] ?? "", 80));
        if (mb_strlen($nombre) < 3) {
            return ["ok" => false, "msg" => "El nombre debe tener al menos 3 caracteres.", "errores" => ["nombre" => "Minimo 3 caracteres."]];
        }
        if (ModeloCategorias::mdlExiste($nombre, $id)) {
            return ["ok" => false, "msg" => "Ya existe otra categoria con ese nombre.", "errores" => ["nombre" => "Categoria duplicada."]];
        }

        $estado = (int)($datos["estado"] ?? 1) === 1 ? 1 : 0;

        if (!ModeloCategorias::mdlEditar($id, $nombre, $estado)) {
            return ["ok" => false, "msg" => "No se pudo actualizar la categoria."];
        }
        auditar("CATEGORIA_EDITAR", "categorias", $id, ["nombre" => $nombre, "estado" => $estado]);
        return ["ok" => true, "msg" => "Categoria actualizada correctamente."];
    }

    static public function ctrEliminar($id)
    {
        $id = (int)$id;
        $categoria = ModeloCategorias::mdlObtener($id);
        if (!$categoria) {
            return ["ok" => false, "msg" => "Categoria no encontrada."];
        }

        $filas = ModeloCategorias::mdlListar(false, "");
        foreach ($filas as $fila) {
            if ((int)$fila["id"] === $id && (int)$fila["total_productos"] > 0) {
                return [
                    "ok" => false,
                    "msg" => "No se puede eliminar: hay " . (int)$fila["total_productos"] . " productos asociados. Desactiva la categoria en su lugar.",
                ];
            }
        }

        if (!ModeloCategorias::mdlEliminar($id)) {
            return ["ok" => false, "msg" => "No se pudo eliminar la categoria."];
        }
        auditar("CATEGORIA_ELIMINAR", "categorias", $id, ["nombre" => $categoria["nombre"]]);
        return ["ok" => true, "msg" => "Categoria eliminada."];
    }
}
