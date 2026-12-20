<?php

require_once "../../controladores/ventas.controlador.php";
require_once "../../modelo/ventas.modelo.php";

require_once "../../controladores/clientes.controlador.php";
require_once "../../modelo/clientes.modelo.php";

require_once "../../controladores/usuarios.controlador.php";
require_once "../../modelo/usuarios.modelo.php";

require_once "../../controladores/productos.controlador.php";
require_once "../../modelo/productos.modelo.php";



class imprimirFactura{

public $codigo;

public function traerImpresionFactura(){

//TRAEMOS LA INFORMACIÓN DE LA VENTA

$itemVenta = "codigo";
$valorVenta = $this->codigo;

$respuestaVenta = ControladorVentas::ctrMostrarVentas($itemVenta, $valorVenta);

$fecha = substr($respuestaVenta["fecha"],0,-8);
$productos = json_decode($respuestaVenta["productos"], true);
$neto = number_format($respuestaVenta["neto"],2);
$impuesto = number_format($respuestaVenta["impuesto"],2);
$total = number_format($respuestaVenta["total"],2);

//TRAEMOS LA INFORMACIÓN DEL CLIENTE

$itemCliente = "id";
$valorCliente = $respuestaVenta["id_cliente"];

$respuestaCliente = ControladorClientes::ctrMostrarClientes($itemCliente, $valorCliente);

//TRAEMOS LA INFORMACIÓN DEL VENDEDOR

$itemVendedor = "id";
$valorVendedor = $respuestaVenta["id_vendedor"];

$respuestaVendedor = ControladorUsuarios::ctrMostrarUsuarios($itemVendedor, $valorVendedor);

//REQUERIMOS LA CLASE TCPDF

require_once('tcpdf_include.php');

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

$pdf->AddPage('P', 'A7');

//---------------------------------------------------------

$bloque1 = <<<EOF

<table style="font-size:11px; text-align:center">

	<tr>		
		<td style="width:160px;">
	
			<div>
				
				N° TICKET: $valorVenta


				<br>
				Fecha: $fecha


				
				<br><br>					
				Cliente: $respuestaCliente[nombre]

				<br >

			</div>

		</td>

	</tr>


</table>


<table style="font-size:10px; font-weight: bolder; ">

		<tr>
		
		<td style="font-size:8px; border: -1px solid #666; background-color:white; width:23%; text-align:center">Items</td>
		<td style="font-size:8px;border: 1px solid #666; background-color:white; width:20%; text-align:center">Jaba</td>
		<td style="font-size:8px;border: 1px solid #666; background-color:white; width:18%; text-align:center">Celda</td>
		<td style="font-size:8px;border: 1px solid #666; background-color:white; width:25%; text-align:center">Peso</td>

		</tr>

	</table>
EOF;

$pdf->writeHTML($bloque1, false, false, false, false, '');

// ---------------------------------------------------------


foreach ($productos as $key => $item) {

$key2 = 1 + $key2;
$valorUnitario = number_format($item["precio"], 2);

$precioTotal = number_format($item["total"], 2);

$itemProducto = "descripcion";
$valorProducto = $item["descripcion"];
$orden = null;

$respuestaProducto = ControladorProductos::ctrMostrarProductos($itemProducto, $valorProducto, $orden);

$valorUnitario2 = $respuestaProducto["descripcion2"];


$bloque2 = <<<EOF

<table style="font-size:9px;">

	<tr>
	
		<td  style="font-size:7px;border: 1px solid #666; background-color:white; width:23%; text-align:center">
		$valorUnitario2
		</td>
		<td  style="font-size:7px;border: 1px solid #666; background-color:white; width:20%; text-align:center">
		$item[cantidadjaba]
		</td>
		<td  style="font-size:7px;border: 1px solid #666; background-color:white; width:18%; text-align:center">
		$item[cantidadcelda]
		</td>
		<td  style="font-size:7px;border: 1px solid #666; background-color:white; width:25%; text-align:center">
		$item[peso]
		</td>
		
	</tr>

</table>

EOF;

$pdf->writeHTML($bloque2, false, false, false, false, '');

}

// ---------------------------------------------------------

$bloque3 = <<<EOF







EOF;

$pdf->writeHTML($bloque3, false, false, false, false, '');

// ---------------------------------------------------------
//SALIDA DEL ARCHIVO 

//$pdf->Output('factura.pdf', 'D');
ob_end_clean();
$pdf->Output('factura.pdf');

}

}

$factura = new imprimirFactura();
$factura -> codigo = $_GET["codigo"];
$factura -> traerImpresionFactura();
?>