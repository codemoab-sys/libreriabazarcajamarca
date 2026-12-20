-- =====================================================================
-- ACTUALIZACION 017 - SUNAT_TRANSACTION PARA NUBEFACT (OSE)
-- Agrega la clave de configuracion exigida por la guia de la API.
-- No modifica ni elimina claves existentes.
-- =====================================================================
INSERT INTO `configuracion` (`clave`, `valor`, `grupo`, `tipo`, `editable`)
VALUES ('nubefact_sunat_transaction', '1', 'NUBEFACT', 'TEXTO', 1)
ON DUPLICATE KEY UPDATE `clave` = `clave`;
