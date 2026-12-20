<?php
require_once "modelo/conexion.php";

$idVenta = $_POST['idVenta'];

$stmt = Conexion::conectar()->prepare("SELECT * FROM venta23 WHERE id_cliente = :id_cliente");
$stmt->bindParam(":id_cliente", $idVenta, PDO::PARAM_INT);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    echo "<table class='table'>";
    echo "<tr><th>Tipo</th><th>Fecha</th><th>Cantidad</th></tr>";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>VENTA</td>";
        echo "<td>" . htmlspecialchars($row['fecha']) . "</td>";
        echo "<td>" . htmlspecialchars($row['total']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "(0) No se encontraron Cuadres ";
}