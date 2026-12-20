-- =====================================================================
-- ACTUALIZACION 018 - REFERENCIA DE APERTURA DE CAJA
-- Solo agrega una columna. Idempotente, sin borrados.
-- =====================================================================
SET @db = DATABASE();
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'caja_aperturas'
      AND COLUMN_NAME = 'numero_referencia') > 0,
  'SELECT 1',
  'ALTER TABLE `caja_aperturas` ADD COLUMN `numero_referencia` VARCHAR(10) NULL DEFAULT NULL AFTER `monto_inicial`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
