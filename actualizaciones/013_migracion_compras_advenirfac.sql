-- =====================================================================
-- ACTUALIZACION 013 - IMPORTACION DE COMPRAS DESDE ADVENIRFAC
-- Solo agrega columnas/indices. Idempotente, sin borrar ni modificar filas.
-- =====================================================================

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras'
      AND COLUMN_NAME = 'id_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `compras` ADD COLUMN `id_origen` INT UNSIGNED NULL DEFAULT NULL AFTER `id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras'
      AND COLUMN_NAME = 'datos_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `compras` ADD COLUMN `datos_origen` JSON NULL DEFAULT NULL AFTER `observaciones`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras'
      AND INDEX_NAME = 'uk_compras_id_origen') > 0,
  'SELECT 1',
  'CREATE UNIQUE INDEX `uk_compras_id_origen` ON `compras` (`id_origen`)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle'
      AND COLUMN_NAME = 'id_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `compra_detalle` ADD COLUMN `id_origen` INT UNSIGNED NULL DEFAULT NULL AFTER `id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle'
      AND INDEX_NAME = 'uk_compra_detalle_id_origen') > 0,
  'SELECT 1',
  'CREATE UNIQUE INDEX `uk_compra_detalle_id_origen` ON `compra_detalle` (`id_origen`)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
