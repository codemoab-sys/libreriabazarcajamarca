-- Token de apis.net.pe (consulta DNI/RUC). Se guarda cifrado desde Configuracion.
INSERT INTO `configuracion` (`clave`, `valor`, `grupo`, `tipo`, `editable`) VALUES
  ('apis_net_pe_token', '', 'CONSULTAS', 'SECRETO', 1)
ON DUPLICATE KEY UPDATE `clave` = `clave`;
