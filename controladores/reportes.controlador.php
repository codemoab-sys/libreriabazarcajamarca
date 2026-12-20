<?php

require_once __DIR__ . "/../modelo/reportes.modelo.php";

/*=============================================
CONTROLADOR DE REPORTES
=============================================*/

class ControladorReportes
{
    const ADMIN = ["SuperAdministrador", "Administrador"];
    const ALMACEN = ["SuperAdministrador", "Administrador", "Almacen"];
    const CAJA = ["SuperAdministrador", "Administrador", "Caja"];

    /* Mapa de reportes: titulo, roles, modelo y columnas */
    const REPORTES = [
        "ventas_fecha" => [
            "titulo" => "Ventas por fecha",
            "descripcion" => "Totales de ventas confirmadas agrupados por día.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => ["usuario"],
            "metodo" => "mdlVentasPorFecha",
            "columnas" => [
                "fecha" => ["label" => "Fecha", "tipo" => "texto"],
                "cantidad" => ["label" => "N.º ventas", "tipo" => "entero", "total" => true],
                "total" => ["label" => "Total (S/)", "tipo" => "dinero", "total" => true],
                "igv" => ["label" => "IGV (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "ventas_producto" => [
            "titulo" => "Ventas por producto",
            "descripcion" => "Productos más vendidos con su utilidad bruta.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => ["usuario"],
            "metodo" => "mdlVentasPorProducto",
            "columnas" => [
                "codigo" => ["label" => "Código", "tipo" => "texto"],
                "producto" => ["label" => "Producto", "tipo" => "texto"],
                "cantidad" => ["label" => "Unidades", "tipo" => "entero", "total" => true],
                "total" => ["label" => "Total (S/)", "tipo" => "dinero", "total" => true],
                "utilidad" => ["label" => "Utilidad (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "ventas_usuario" => [
            "titulo" => "Ventas por usuario",
            "descripcion" => "Volumen de ventas por cajero o vendedor.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlVentasPorUsuario",
            "columnas" => [
                "usuario" => ["label" => "Usuario", "tipo" => "texto"],
                "cuenta" => ["label" => "Cuenta", "tipo" => "texto"],
                "cantidad" => ["label" => "N.º ventas", "tipo" => "entero", "total" => true],
                "total" => ["label" => "Total (S/)", "tipo" => "dinero", "total" => true],
                "igv" => ["label" => "IGV (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "ventas_metodo" => [
            "titulo" => "Ventas por método de pago",
            "descripcion" => "Distribución de los pagos recibidos.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlVentasPorMetodo",
            "columnas" => [
                "metodo" => ["label" => "Método", "tipo" => "texto"],
                "es_efectivo" => ["label" => "Tipo", "tipo" => "booleanoEfectivo"],
                "operaciones" => ["label" => "Operaciones", "tipo" => "entero", "total" => true],
                "monto" => ["label" => "Monto (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "tickets" => [
            "titulo" => "Tickets internos",
            "descripcion" => "Tickets impresos en el punto de venta.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlTickets",
            "columnas" => [
                "codigo" => ["label" => "Código", "tipo" => "texto"],
                "serie" => ["label" => "Serie", "tipo" => "texto"],
                "numero" => ["label" => "N.º", "tipo" => "entero"],
                "fecha" => ["label" => "Fecha", "tipo" => "texto"],
                "cliente" => ["label" => "Cliente", "tipo" => "texto"],
                "total" => ["label" => "Total (S/)", "tipo" => "dinero", "total" => true],
                "estado" => ["label" => "Estado", "tipo" => "estadoVenta"],
                "impresiones" => ["label" => "Impresiones", "tipo" => "entero"],
            ],
        ],
        "comprobantes" => [
            "titulo" => "Comprobantes electrónicos",
            "descripcion" => "Facturas y boletas emitidas, pendientes o rechazadas.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlComprobantes",
            "columnas" => [
                "serie" => ["label" => "Serie", "tipo" => "texto"],
                "tipo_de_comprobante" => ["label" => "Tipo", "tipo" => "tipoComprobante"],
                "estado" => ["label" => "Estado", "tipo" => "estadoComprobante"],
                "cantidad" => ["label" => "Emitidos", "tipo" => "entero", "total" => true],
                "total" => ["label" => "Monto (S/)", "tipo" => "dinero", "total" => true],
                "rechazados" => ["label" => "Rechazados SUNAT", "tipo" => "entero", "total" => true],
            ],
        ],
        "comprobantes_pendientes" => [
            "titulo" => "Comprobantes pendientes de verificación",
            "descripcion" => "Documentos enviados a NubeFact cuyo estado real se desconoce. "
                . "Deben verificarse antes de reemitir para no duplicarlos.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlComprobantesPendientes",
            "columnas" => [
                "serie" => ["label" => "Serie", "tipo" => "texto"],
                "numero" => ["label" => "N.º", "tipo" => "entero"],
                "tipo_de_comprobante" => ["label" => "Tipo", "tipo" => "tipoComprobante"],
                "estado" => ["label" => "Estado", "tipo" => "estadoComprobante"],
                "cliente_denominacion" => ["label" => "Cliente", "tipo" => "texto"],
                "fecha_emision" => ["label" => "Emisión", "tipo" => "texto"],
                "intentos" => ["label" => "Intentos", "tipo" => "entero", "total" => true],
                "total" => ["label" => "Monto (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "comprobantes_rechazados" => [
            "titulo" => "Comprobantes rechazados o con errores",
            "descripcion" => "Documentos que SUNAT no acepto, con el detalle del rechazo.",
            "roles" => "ADMIN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlComprobantesRechazados",
            "columnas" => [
                "serie" => ["label" => "Serie", "tipo" => "texto"],
                "numero" => ["label" => "N.º", "tipo" => "entero"],
                "tipo_de_comprobante" => ["label" => "Tipo", "tipo" => "tipoComprobante"],
                "cliente_denominacion" => ["label" => "Cliente", "tipo" => "texto"],
                "fecha_emision" => ["label" => "Emisión", "tipo" => "texto"],
                "sunat_responsecode" => ["label" => "Cód. SUNAT", "tipo" => "texto"],
                "sunat_description" => ["label" => "Detalle del rechazo", "tipo" => "texto"],
                "total" => ["label" => "Monto (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "compras_fecha" => [
            "titulo" => "Compras por fecha",
            "descripcion" => "Compras registradas agrupadas por día.",
            "roles" => "ALMACEN",
            "fechas" => true,
            "filtros" => ["proveedor"],
            "metodo" => "mdlComprasPorFecha",
            "columnas" => [
                "fecha" => ["label" => "Fecha", "tipo" => "texto"],
                "compras" => ["label" => "N.º compras", "tipo" => "entero", "total" => true],
                "subtotal" => ["label" => "Subtotal (S/)", "tipo" => "dinero", "total" => true],
                "igv" => ["label" => "IGV (S/)", "tipo" => "dinero", "total" => true],
                "total" => ["label" => "Total (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "compras_proveedor" => [
            "titulo" => "Compras por proveedor",
            "descripcion" => "Montos comprados a cada proveedor.",
            "roles" => "ALMACEN",
            "fechas" => true,
            "filtros" => ["proveedor"],
            "metodo" => "mdlComprasPorProveedor",
            "columnas" => [
                "proveedor" => ["label" => "Proveedor", "tipo" => "texto"],
                "documento" => ["label" => "RUC/DNI", "tipo" => "texto"],
                "compras" => ["label" => "N.º compras", "tipo" => "entero", "total" => true],
                "total" => ["label" => "Total (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "caja_aperturas" => [
            "titulo" => "Aperturas y cierres de caja",
            "descripcion" => "Arqueos con sus diferencias.",
            "roles" => "CAJA",
            "fechas" => true,
            "filtros" => ["usuario"],
            "metodo" => "mdlAperturas",
            "columnas" => [
                "fecha_apertura" => ["label" => "Apertura", "tipo" => "texto"],
                "usuario" => ["label" => "Cajero", "tipo" => "texto"],
                "monto_inicial" => ["label" => "Inicial (S/)", "tipo" => "dinero"],
                "monto_esperado" => ["label" => "Esperado (S/)", "tipo" => "dinero"],
                "monto_contado" => ["label" => "Contado (S/)", "tipo" => "dinero"],
                "diferencia" => ["label" => "Diferencia (S/)", "tipo" => "dinero", "total" => true],
                "estado" => ["label" => "Estado", "tipo" => "estadoCaja"],
            ],
        ],
        "caja_movimientos" => [
            "titulo" => "Ingresos y egresos de caja",
            "descripcion" => "Movimientos manuales agrupados por día.",
            "roles" => "CAJA",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlMovimientosCaja",
            "columnas" => [
                "fecha" => ["label" => "Fecha", "tipo" => "texto"],
                "tipo" => ["label" => "Tipo", "tipo" => "tipoMovimiento"],
                "metodo" => ["label" => "Método", "tipo" => "texto"],
                "operaciones" => ["label" => "Operaciones", "tipo" => "entero", "total" => true],
                "monto" => ["label" => "Monto (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "bajo_stock" => [
            "titulo" => "Productos con bajo stock",
            "descripcion" => "Productos por debajo de su stock mínimo.",
            "roles" => "ALMACEN",
            "fechas" => false,
            "filtros" => [],
            "metodo" => "mdlBajoStock",
            "columnas" => [
                "codigo" => ["label" => "Código", "tipo" => "texto"],
                "nombre" => ["label" => "Producto", "tipo" => "texto"],
                "categoria" => ["label" => "Categoría", "tipo" => "texto"],
                "stock" => ["label" => "Stock", "tipo" => "decimal"],
                "stock_minimo" => ["label" => "Mínimo", "tipo" => "decimal"],
                "precio_venta" => ["label" => "Precio (S/)", "tipo" => "dinero"],
            ],
        ],
        "stock_negativo" => [
            "titulo" => "Productos en negativo (deben)",
            "descripcion" => "Vendidos sin existencia: el stock negativo indica las unidades que deben reponerse con la próxima compra.",
            "roles" => "ALMACEN",
            "fechas" => false,
            "filtros" => [],
            "metodo" => "mdlStockNegativo",
            "columnas" => [
                "codigo" => ["label" => "Código", "tipo" => "texto"],
                "nombre" => ["label" => "Producto", "tipo" => "texto"],
                "categoria" => ["label" => "Categoría", "tipo" => "texto"],
                "stock" => ["label" => "Debe (unid.)", "tipo" => "decimal"],
                "stock_minimo" => ["label" => "Mínimo", "tipo" => "decimal"],
                "precio_venta" => ["label" => "Precio (S/)", "tipo" => "dinero"],
            ],
        ],
        "compras_producto" => [
            "titulo" => "Compras por producto",
            "descripcion" => "Qué se compró, en cuántas unidades base y por cuánto.",
            "roles" => "ALMACEN",
            "fechas" => true,
            "filtros" => [],
            "metodo" => "mdlComprasPorProducto",
            "columnas" => [
                "codigo" => ["label" => "Código", "tipo" => "texto"],
                "producto" => ["label" => "Producto", "tipo" => "texto"],
                "unidades" => ["label" => "Unid. base", "tipo" => "decimal", "total" => true],
                "monto" => ["label" => "Monto (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "cuentas_pagar" => [
            "titulo" => "Cuentas por pagar",
            "descripcion" => "Saldo pendiente a proveedores por compras a crédito (no pagadas).",
            "roles" => "ALMACEN",
            "fechas" => false,
            "filtros" => [],
            "metodo" => "mdlCuentasPorPagar",
            "columnas" => [
                "proveedor" => ["label" => "Proveedor", "tipo" => "texto"],
                "compras" => ["label" => "Compras", "tipo" => "entero", "total" => true],
                "saldo" => ["label" => "Saldo (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
        "inventario" => [
            "titulo" => "Inventario actual",
            "descripcion" => "Existencias y valorización del inventario.",
            "roles" => "ALMACEN",
            "fechas" => false,
            "filtros" => [],
            "metodo" => "mdlInventarioActual",
            "columnas" => [
                "codigo" => ["label" => "Código", "tipo" => "texto"],
                "nombre" => ["label" => "Producto", "tipo" => "texto"],
                "categoria" => ["label" => "Categoría", "tipo" => "texto"],
                "stock" => ["label" => "Stock", "tipo" => "decimal"],
                "stock_minimo" => ["label" => "Mínimo", "tipo" => "decimal"],
                "precio_compra" => ["label" => "Compra (S/)", "tipo" => "dinero"],
                "costo" => ["label" => "Costo prom. (S/)", "tipo" => "dinero"],
                "precio_venta" => ["label" => "Venta (S/)", "tipo" => "dinero"],
                "valor_compra" => ["label" => "Valor costo (S/)", "tipo" => "dinero", "total" => true],
                "valor_venta" => ["label" => "Valor venta (S/)", "tipo" => "dinero", "total" => true],
            ],
        ],
    ];

    /*---------------------------------------------
    LISTA DE REPORTES PERMITIDOS PARA EL USUARIO
    ---------------------------------------------*/
    static public function ctrReportes()
    {
        $salida = [];
        foreach (self::REPORTES as $nombre => $def) {
            if (!tiene_acceso(...self::ctrRoles($def))) {
                continue;
            }
            $salida[$nombre] = [
                "titulo" => $def["titulo"],
                "descripcion" => $def["descripcion"],
                "fechas" => (bool)$def["fechas"],
                "filtros" => $def["filtros"],
            ];
        }
        return $salida;
    }

    static private function ctrRoles($def)
    {
        $constante = $def["roles"];
        return self::{$constante};
    }

    /*---------------------------------------------
    DATOS PARA LOS FILTROS
    ---------------------------------------------*/
    static public function ctrMetadatos()
    {
        $pdo = Conexion::conectar();
        $usuarios = $pdo->query("SELECT id, nombre FROM usuarios WHERE estado = 1 ORDER BY nombre")
            ->fetchAll() ?: [];
        $proveedores = $pdo->query("SELECT id, razon_social FROM proveedores WHERE estado = 1 ORDER BY razon_social")
            ->fetchAll() ?: [];

        [$desde, $hasta] = ModeloReportes::mdlRango([]);

        return [
            "reportes" => self::ctrReportes(),
            "usuarios" => $usuarios,
            "proveedores" => $proveedores,
            "fecha_desde" => $desde,
            "fecha_hasta" => $hasta,
        ];
    }

    /*---------------------------------------------
    EJECUCION
    ---------------------------------------------*/
    static public function ctrEjecutar($nombre, $filtros)
    {
        $nombre = (string)$nombre;
        if (!isset(self::REPORTES[$nombre])) {
            return ["codigo" => 400, "msg" => "Reporte no valido."];
        }

        $def = self::REPORTES[$nombre];
        if (!tiene_acceso(...self::ctrRoles($def))) {
            return ["codigo" => 403, "msg" => "No tienes permisos para ver este reporte."];
        }

        $metodo = $def["metodo"];
        $filas = ModeloReportes::{$metodo}($filtros);

        $totales = [];
        foreach ($def["columnas"] as $clave => $columna) {
            if (empty($columna["total"])) {
                continue;
            }
            $suma = 0;
            foreach ($filas as $fila) {
                $suma += (float)($fila[$clave] ?? 0);
            }
            $totales[$clave] = money($suma);
        }

        return [
            "codigo" => 200,
            "datos" => [
                "reporte" => $nombre,
                "titulo" => $def["titulo"],
                "columnas" => $def["columnas"],
                "filas" => $filas,
                "totales" => $totales,
                "total_filas" => count($filas),
            ],
        ];
    }

    /*---------------------------------------------
    RESUMEN DE VENTAS DEL PERIODO (tarjetas KPI)
    ---------------------------------------------*/
    static public function ctrResumen($filtros)
    {
        return ModeloReportes::mdlResumenVentas($filtros);
    }
}
