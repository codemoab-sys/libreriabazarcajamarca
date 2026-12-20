<?php
require_once "modelo/conexion.php";

$idVenta = $_POST['idVenta'];

$stmt = Conexion::conectar()->prepare("SELECT * FROM historialpagos WHERE idcliente = :idcliente AND cuadre >= 1");
$stmt->bindParam(":idcliente", $idVenta, PDO::PARAM_INT);
$stmt->execute();

if ($stmt->rowCount() > 0) {
    echo "<table class='table'>";
    echo "<tr><th hidden>ID</th><th>Tipo</th><th>Fecha</th><th>Cantidad</th><th>Detalle</th></tr>";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td hidden>" . htmlspecialchars($row['id']) . "</td>";
        echo "<td>Cuadre</td>";
        echo "<td>" . htmlspecialchars($row['fecha']) . "</td>";
        echo "<td>" . htmlspecialchars($row['cantidad']) . "</td>";
        echo "<td>" . htmlspecialchars($row['detalle']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "(0) No se encontraron Cuadres ";
}