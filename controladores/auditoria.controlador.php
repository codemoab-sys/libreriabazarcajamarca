<?php

require_once __DIR__ . "/../modelo/auditoria.modelo.php";

/*=============================================
CONTROLADOR DE AUDITORIA
=============================================*/

class ControladorAuditoria
{
    const ROLES = ["SuperAdministrador"];

    static public function ctrListar($filtros = [])
    {
        return ModeloAuditoria::mdlListarPaginado([
            "accion" => limpiarTexto($filtros["accion"] ?? "", 60),
            "id_usuario" => (int)($filtros["id_usuario"] ?? 0),
            "busqueda" => limpiarTexto($filtros["busqueda"] ?? "", 120),
            "fecha_desde" => soloFecha($filtros["fecha_desde"] ?? ""),
            "fecha_hasta" => soloFecha($filtros["fecha_hasta"] ?? ""),
            "pagina" => max(1, (int)($filtros["pagina"] ?? 1)),
            "porPagina" => max(1, min(200, (int)($filtros["porPagina"] ?? 25))),
        ]);
    }

    static public function ctrMetadatos()
    {
        return [
            "acciones" => ModeloAuditoria::mdlAcciones(),
            "usuarios" => ModeloAuditoria::mdlUsuarios(),
        ];
    }
}
