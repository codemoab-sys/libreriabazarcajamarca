-- =====================================================================
-- ACTUALIZACION 015 - CAMPOS ADICIONALES DE COMPRAS/PROVEEDORES
-- Solo columnas con datos reales. Idempotente, sin borrados.
-- NO guarda credenciales del usuario del sistema de origen.
-- =====================================================================

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'serie') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `serie` VARCHAR(10) NULL DEFAULT NULL AFTER `numero_comprobante`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'numero') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `numero` VARCHAR(20) NULL DEFAULT NULL AFTER `serie`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'moneda') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `moneda` CHAR(3) NOT NULL DEFAULT ''PEN'' AFTER `numero`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'tipo_cambio') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `tipo_cambio` DECIMAL(12,4) NOT NULL DEFAULT 1 AFTER `moneda`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'fecha_vencimiento') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `fecha_vencimiento` DATE NULL DEFAULT NULL AFTER `fecha`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'hora_emision') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `hora_emision` VARCHAR(8) NULL DEFAULT NULL AFTER `fecha_vencimiento`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'establecimiento_id') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `establecimiento_id` INT UNSIGNED NULL DEFAULT NULL AFTER `hora_emision`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'condicion_pago_id') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `condicion_pago_id` VARCHAR(2) NULL DEFAULT NULL AFTER `forma_pago`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'grupo_id') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `grupo_id` VARCHAR(2) NULL DEFAULT NULL AFTER `condicion_pago_id`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'external_id') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `external_id` VARCHAR(40) NULL DEFAULT NULL AFTER `grupo_id`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'archivo') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `archivo` VARCHAR(80) NULL DEFAULT NULL AFTER `external_id`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'soap_tipo') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `soap_tipo` VARCHAR(2) NULL DEFAULT NULL AFTER `archivo`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'estado_origen_id') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `estado_origen_id` VARCHAR(2) NULL DEFAULT NULL AFTER `soap_tipo`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'estado_origen') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `estado_origen` VARCHAR(40) NULL DEFAULT NULL AFTER `estado_origen_id`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'total_valor') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `total_valor` DECIMAL(12,2) NULL DEFAULT NULL AFTER `igv`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'total_gravado') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `total_gravado` DECIMAL(12,2) NULL DEFAULT NULL AFTER `total_valor`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'total_impuestos') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `total_impuestos` DECIMAL(12,2) NULL DEFAULT NULL AFTER `total_gravado`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compras' AND COLUMN_NAME = 'descuentos') > 0,
  'SELECT 1', 'ALTER TABLE `compras` ADD COLUMN `descuentos` JSON NULL DEFAULT NULL AFTER `datos_origen`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Proveedores: ubigeo y descripciones que la fuente trae con datos.
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'proveedores' AND COLUMN_NAME = 'ubigeo') > 0,
  'SELECT 1', 'ALTER TABLE `proveedores` ADD COLUMN `ubigeo` VARCHAR(6) NULL DEFAULT NULL AFTER `numero_documento`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'proveedores' AND COLUMN_NAME = 'departamento') > 0,
  'SELECT 1', 'ALTER TABLE `proveedores` ADD COLUMN `departamento` VARCHAR(80) NULL DEFAULT NULL AFTER `ubigeo`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'proveedores' AND COLUMN_NAME = 'provincia') > 0,
  'SELECT 1', 'ALTER TABLE `proveedores` ADD COLUMN `provincia` VARCHAR(80) NULL DEFAULT NULL AFTER `departamento`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'proveedores' AND COLUMN_NAME = 'distrito') > 0,
  'SELECT 1', 'ALTER TABLE `proveedores` ADD COLUMN `distrito` VARCHAR(80) NULL DEFAULT NULL AFTER `provincia`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
