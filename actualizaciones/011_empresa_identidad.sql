-- Identidad de la empresa: razon social y RUC usados en tickets y comprobantes.
-- Migracion idempotente: no altera otras claves de configuracion.
INSERT INTO `configuracion` (`clave`, `valor`, `grupo`, `tipo`, `editable`) VALUES
  ('empresa_razon_social', 'LIBRERIA BAZAR CAJAMARCA E.I.R.L.', 'EMPRESA', 'TEXTO', 1),
  ('empresa_ruc', '20608763971', 'EMPRESA', 'TEXTO', 1)
ON DUPLICATE KEY UPDATE `clave` = `clave`;

UPDATE `configuracion` SET `valor` = 'LIBRERIA BAZAR CAJAMARCA E.I.R.L.' WHERE `clave` = 'empresa_razon_social';
UPDATE `configuracion` SET `valor` = '20608763971' WHERE `clave` = 'empresa_ruc';
