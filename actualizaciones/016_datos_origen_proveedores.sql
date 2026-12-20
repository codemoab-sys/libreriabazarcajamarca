-- =====================================================================
-- ACTUALIZACION 016 - DATOS ORIGEN DE PROVEEDORES
-- Idempotente, solo agrega una columna.
-- =====================================================================
SET @db = DATABASE();
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'proveedores' AND COLUMN_NAME = 'datos_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `proveedores` ADD COLUMN `datos_origen` JSON NULL DEFAULT NULL AFTER `distrito`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
