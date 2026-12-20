-- =====================================================================
-- ACTUALIZACION 014 - CAMPOS ADICIONALES DE CLIENTES (ADVENIRFAC)
-- Solo columnas con datos en la fuente. Idempotente, sin borrados.
-- =====================================================================

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'datos_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `datos_origen` JSON NULL DEFAULT NULL AFTER `id_origen`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'descripcion_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `descripcion_origen` VARCHAR(200) NULL DEFAULT NULL AFTER `nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'documento_tipo_descripcion') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `documento_tipo_descripcion` VARCHAR(60) NULL DEFAULT NULL AFTER `descripcion_origen`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'tipo_descuento') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `tipo_descuento` VARCHAR(2) NULL DEFAULT NULL AFTER `documento_tipo_descripcion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'pais') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `pais` VARCHAR(2) NULL DEFAULT NULL AFTER `tipo_descuento`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'nacionalidad') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `nacionalidad` VARCHAR(2) NULL DEFAULT NULL AFTER `pais`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'codigo_barras') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `codigo_barras` VARCHAR(60) NULL DEFAULT NULL AFTER `nacionalidad`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'codigo_establecimiento') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `codigo_establecimiento` VARCHAR(10) NULL DEFAULT NULL AFTER `codigo_barras`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'condicion') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `condicion` VARCHAR(20) NULL DEFAULT NULL AFTER `codigo_establecimiento`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'departamento_id') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `departamento_id` VARCHAR(4) NULL DEFAULT NULL AFTER `condicion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'departamento') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `departamento` VARCHAR(80) NULL DEFAULT NULL AFTER `departamento_id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'provincia_id') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `provincia_id` VARCHAR(6) NULL DEFAULT NULL AFTER `departamento`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'provincia') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `provincia` VARCHAR(80) NULL DEFAULT NULL AFTER `provincia_id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'distrito') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `distrito` VARCHAR(80) NULL DEFAULT NULL AFTER `provincia`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'tipo_persona') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `tipo_persona` VARCHAR(30) NULL DEFAULT NULL AFTER `distrito`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'agente_retencion') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `agente_retencion` TINYINT(1) NOT NULL DEFAULT 0 AFTER `tipo_persona`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'habilitado') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `habilitado` TINYINT(1) NOT NULL DEFAULT 1 AFTER `agente_retencion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'fecha_actualizacion') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `fecha_actualizacion` DATETIME NULL DEFAULT NULL AFTER `fecha_alta`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'direcciones') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `direcciones` JSON NULL DEFAULT NULL AFTER `datos_origen`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'ubicacion') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `ubicacion` JSON NULL DEFAULT NULL AFTER `direcciones`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
