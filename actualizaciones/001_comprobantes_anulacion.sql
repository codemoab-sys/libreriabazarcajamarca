-- =====================================================================
-- ACTUALIZACION 001 - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
--
-- Soporte de la comunicacion de baja (anulacion electronica).
-- Antes, al anular un comprobante se marcaba localmente como ANULADA
-- aunque NubeFact hubiera fallado, y la respuesta de la baja se perdia.
-- Con estos campos se guarda la respuesta real de la API y el estado
-- de la comunicacion de baja, de modo que la anulacion solo se marca
-- cuando SUNAT/NubeFact la confirma.
--
-- Compatible con MySQL 8.x y MariaDB 10.x.
-- Ejecutar UNA sola vez sobre la base ya instalada:
--   mysql -uroot bdmsramelina < actualizaciones/001_comprobantes_anulacion.sql
--
-- No elimina datos ni modifica columnas existentes.
-- =====================================================================

USE `bdmsramelina`;

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'comprobantes_electronicos'
      AND COLUMN_NAME = 'sunat_ticket_numero') > 0,
  'SELECT 1',
  'ALTER TABLE `comprobantes_electronicos`
     ADD COLUMN `sunat_ticket_numero` VARCHAR(50) NULL DEFAULT NULL AFTER `sunat_soap_error`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'comprobantes_electronicos'
      AND COLUMN_NAME = 'anulacion_motivo') > 0,
  'SELECT 1',
  'ALTER TABLE `comprobantes_electronicos`
     ADD COLUMN `anulacion_motivo` VARCHAR(255) NULL DEFAULT NULL AFTER `sunat_ticket_numero`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'comprobantes_electronicos'
      AND COLUMN_NAME = 'anulacion_estado') > 0,
  'SELECT 1',
  'ALTER TABLE `comprobantes_electronicos`
     ADD COLUMN `anulacion_estado` VARCHAR(20) NULL DEFAULT NULL AFTER `anulacion_motivo`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'comprobantes_electronicos'
      AND COLUMN_NAME = 'anulacion_json') > 0,
  'SELECT 1',
  'ALTER TABLE `comprobantes_electronicos`
     ADD COLUMN `anulacion_json` LONGTEXT NULL DEFAULT NULL AFTER `anulacion_estado`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Estados posibles de `anulacion_estado`:
--   NULL      -> no se ha solicitado la baja
--   PENDIENTE -> baja enviada, sin confirmacion de SUNAT
--   ACEPTADA  -> baja aceptada por SUNAT
--   RECHAZADA -> SUNAT rechazo la comunicacion de baja
