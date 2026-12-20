<?php
require_once "modelo/conexion.php";

$idVenta = $_POST['idVenta'];

$stmt = Conexion::conectar()->prepare("SELECT * FROM historialpagosold WHERE idcliente = :idcliente");
$stmt->bindParam(":idcliente", $idVenta, PDO::PARAM_INT);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    echo "<table class='table'>";
    echo "<tr><th>Tipo</th><th>Fecha</th><th>Cantidad</th></tr>";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>PAGO</td>";
        echo "<td>" . htmlspecialchars($row['fecha']) . "</td>";
        echo "<td>" . htmlspecialchars($row['cantidad']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "(0) No se encontraron Cuadres ";
}