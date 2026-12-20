<?php

date_default_timezone_set('America/Lima');

require_once "modelo/config.php";
require_once "modelo/util.php";

require_once "controladores/plantilla.controlador.php";
require_once "controladores/usuarios.controlador.php";
require_once "controladores/categorias.controlador.php";
require_once "controladores/productos.controlador.php";
require_once "controladores/clientes.controlador.php";
require_once "controladores/proveedores.controlador.php";
require_once "controladores/caja.controlador.php";
require_once "controladores/compras.controlador.php";
require_once "controladores/inventario.controlador.php";
require_once "controladores/pos.controlador.php";
require_once "controladores/configuracion.controlador.php";
require_once "controladores/reportes.controlador.php";
require_once "controladores/comprobantes.controlador.php";
require_once "controladores/metodos_pago.controlador.php";
require_once "controladores/auditoria.controlador.php";
require_once "controladores/importar_productos.controlador.php";

require_once "modelo/usuarios.modelo.php";
require_once "modelo/categorias.modelo.php";
require_once "modelo/productos.modelo.php";
require_once "modelo/clientes.modelo.php";
require_once "modelo/proveedores.modelo.php";
require_once "modelo/caja.modelo.php";
require_once "modelo/compras.modelo.php";
require_once "modelo/inventario.modelo.php";
require_once "modelo/pos.modelo.php";
require_once "modelo/reportes.modelo.php";
require_once "modelo/comprobantes.modelo.php";
require_once "modelo/metodos_pago.modelo.php";


$plantilla = new ControladorPlantilla();
$plantilla->ctrPlantilla();

?>
