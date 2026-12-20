-- Permisos para editar el precio de venta en el POS.
-- El precio base siempre es el del catalogo; estos ajustes solo autorizan
-- la modificacion en mostrador y fijan si puede bajar del costo.
INSERT INTO `configuracion` (`clave`, `valor`, `grupo`, `tipo`, `editable`) VALUES
  ('pos_precio_editar_roles', 'SuperAdministrador,Administrador', 'POS', 'TEXTO', 1),
  ('pos_precio_minimo_costo', '1', 'POS', 'BOOLEANO', 1)
ON DUPLICATE KEY UPDATE `clave` = `clave`;
