<?php
require_once "modelo/conexion.php";

$codigoVenta = $_POST['codigoVenta'];

$stmt = Conexion::conectar()->prepare("SELECT * FROM ventas WHERE idmasiva = :idmasiva");
$stmt->bindParam(":idmasiva", $codigoVenta, PDO::PARAM_INT);
$stmt->execute();

$ventas = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($ventas);