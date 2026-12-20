<?php

require_once "../../controladores/masiva.controlador.php";
require_once "../../modelo/masiva.modelo.php";

class imprimirFactura
{

	public $codigo;

	public function traerImpresionFactura()
	{

		//TRAEMOS LA INFORMACIÓN DE LA VENTA
		$itemVenta = "codigo";
		$valorVenta = $_GET["id"];

		$respuestaVenta = ControladorMaiva::cotrMostrarvermasiva1($itemVenta, $valorVenta);

		$idpago = ($respuestaVenta["codigo"]);
		$fecha = $respuestaVenta["fecha"];
		$fecha_sin_hora = date("Y-m-d", strtotime($fecha));

		$fechaa = $respuestaVenta["fecha"];
		$fecha_sin_hora = date("Y-m-d", strtotime($fechaa)); // Extracting date without time

		$fecha = $fecha_sin_hora;


		$total = ($respuestaVenta["total"]);
		$cliente = ($respuestaVenta["cliente"]);

		$detallwe = ($respuestaVenta["productos"]);
		$productosArray = json_decode($detallwe, true); // The `true` parameter returns an associative array.
		$productosArraya = $productosArray[0]['descripcion'];

		$detalle = preg_replace('/\s*\(.*?\)\s*/', '', $productosArraya);
		$cantidadcelda = $productosArray[0]['cantidadcelda'];
		$pesos = $productosArray[0]['peso'];

		require_once('tcpdf_include.php');

		$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);

		// Elimina los márgenes
		$pdf->SetMargins(5, 5, 5);

		// Cambia el tamaño de la página a una altura mínima (en mm)
		$pdf->AddPage('P', array(80, 68)); // Ancho: 80mm, Alto: 68mm

		//---------------------------------------------------------

		// Estilos CSS para mejorar la presentación
		$estilos = <<<EOF
<style>
    .titulo {
        font-size: 11px;
        font-weight: bold;
    }
    
    .detalle {
        font-size: 8px;
    }
    .table {
        border-collapse: collapse;
    }
    .table, .table td, .table th {
        border: 1px solid black;
    }
</style>
EOF;
		$pdf->writeHTML($estilos, true, false, false, false, '');

		// Encabezado de la factura
		$encabezado = <<<EOF

EOF;
		$pdf->writeHTML($encabezado, true, false, false, false, '');

		$bloque1 = <<<EOF
		<table class="detalle table" style="width:100%;text-align: center;">
		<tr>        
        <td>
            <b>VENTA N°:</b> $idpago <br>
            <b>FECHA:</b> $fecha
        </td>
    </tr>
</table>
EOF;

		$pdf->writeHTML($bloque1, true, false, false, false, '');

		$bloque3 = <<<EOF
<table class="detalle table" style="width:100%;">
    <tr>
        <td style="font-size: 12px;">
            <b>CLIENTE:</b> $cliente
        </td>
    </tr>
    <tr>
			 <td>
				
			</td>
			</tr>
</table>

<table class="detalle table" style="width: 100%; font-size: 8px; border-collapse: collapse; border: 1px solid black;">
    <tr>
        <td style="width: 27%;text-align: center; border: 1px solid black;">
            Producto:
        </td>
        <td style="width: 25%;text-align: center; border: 1px solid black;">
            Celda: 
        </td>
        <td style="width: 25%;text-align: center; border: 1px solid black;">
            Peso: 
        </td>
        <td style="width: 25%;text-align: center; border: 1px solid black;">
            Total: 
        </td>
    </tr>
    
    <tr>
        <td style="width: 27%; border: 1px solid black;">
            $detalle
        </td>
        <td style="width: 25%;text-align: center; border: 1px solid black;">
            $cantidadcelda
        </td>
        <td style="width: 25%;text-align: center; border: 1px solid black;">
            $pesos
        </td>
        <td style="width: 25%;text-align: center; border: 1px solid black;">
            $total
        </td>
    </tr>
</table>



		
EOF;

		$pdf->writeHTML($bloque3, true, false, false, false, '');

		// Pie de página
		$pie_pagina = <<<EOF

		


	
EOF;
		$pdf->writeHTML($pie_pagina, true, false, false, false, '');

		// ---------------------------------------------------------
		//SALIDA DEL ARCHIVO 
		ob_end_clean();
		$pdf->Output('factura.pdf');
	}
}

$factura = new imprimirFactura();
$factura->codigo = $_GET["codigo"];
$factura->traerImpresionFactura();