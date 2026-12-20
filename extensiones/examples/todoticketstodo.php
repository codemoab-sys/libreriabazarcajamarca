<?php

require_once "../../controladores/masiva.controlador.php";
require_once "../../modelo/masiva.modelo.php";
require_once('tcpdf_include.php'); // Mover esta línea al inicio del archivo o donde sea adecuado

class ImprimirFactura
{
    public function traerImpresionFacturas()
    {
        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(5, 5, 5);

		$valorVenta = $_GET["id"];

			$respuestaVenta = ControladorMaiva::cotrMostrarvermasivatodo("idmasiva", $valorVenta);

                foreach ($respuestaVenta as $key => $value) {
                    // Obtener los detalles de la venta
                    $idpago = $value["codigo"];
                    $fecha = date("Y-m-d", strtotime($value["fecha"]));
                    $total = $value["total"];
                    $cliente = $value["cliente"];
                    $productosArray = json_decode($value["productos"], true);
                    $productosArraya = $productosArray[0]['descripcion'];
                    $detalle = preg_replace('/\s*\(.*?\)\s*/', '', $productosArraya);
                    $cantidadcelda = $productosArray[0]['cantidadcelda'];
                    $pesos = $productosArray[0]['peso'];

                    // Construir el contenido de la factura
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

                    // Escribir el contenido en el PDF
                    $pdf->AddPage('P', array(80, 68));
                    $pdf->writeHTML($bloque1, true, false, false, false, '');
                    $pdf->writeHTML($bloque3, true, false, false, false, '');
                }
           

        ob_end_clean();
        $pdf->Output('facturas.pdf');
    }
}

// Obtener los códigos de venta de la URL, suponiendo que están definidos
$codigosVentas = array($_GET["codigo1"], $_GET["codigo2"], $_GET["codigo3"]);

// Instanciar la clase e imprimir las facturas
$imprimirFacturas = new ImprimirFactura();
$imprimirFacturas->traerImpresionFacturas($codigosVentas);
?>