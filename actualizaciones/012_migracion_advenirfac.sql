-- =====================================================================
-- ACTUALIZACION 012 - MIGRACION DESDE ADVENIRFAC
--
-- Anade campos necesarios para importar el catalogo de Advenirfac sin
-- perder informacion. SOLO agrega columnas/indices: no borra ni modifica
-- filas existentes. Idempotente (comprueba information_schema).
-- =====================================================================

-- Sin USE fijo: se aplica sobre la BD seleccionada al ejecutar el script.
SET @db = DATABASE();

-- productos: id de origen (para reimportar sin duplicar), moneda,
-- IGV de compra, flag de venta por monto, nombre secundario y JSON crudo.
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND COLUMN_NAME = 'id_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `id_origen` INT UNSIGNED NULL DEFAULT NULL AFTER `id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND COLUMN_NAME = 'moneda') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `moneda` CHAR(3) NOT NULL DEFAULT ''PEN'' AFTER `precio_venta`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND COLUMN_NAME = 'tipo_igv_compra') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `tipo_igv_compra` VARCHAR(2) NULL DEFAULT NULL AFTER `tipo_igv`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND COLUMN_NAME = 'calcular_cantidad') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `calcular_cantidad` TINYINT(1) NOT NULL DEFAULT 0 AFTER `tipo_igv_compra`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND COLUMN_NAME = 'nombre_secundario') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `nombre_secundario` VARCHAR(150) NULL DEFAULT NULL AFTER `nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND COLUMN_NAME = 'datos_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `datos_origen` JSON NULL DEFAULT NULL AFTER `fecha_actualizacion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos'
      AND INDEX_NAME = 'uk_productos_id_origen') > 0,
  'SELECT 1',
  'CREATE UNIQUE INDEX `uk_productos_id_origen` ON `productos` (`id_origen`)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- producto_presentaciones: id de origen, codigo de barras propio y
-- lista de precios 1/2/3 (Advenirfac guarda hasta 3 precios por presentacion).
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'id_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones` ADD COLUMN `id_origen` INT UNSIGNED NULL DEFAULT NULL AFTER `id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'codigo_barras') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones` ADD COLUMN `codigo_barras` VARCHAR(30) NULL DEFAULT NULL AFTER `nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'precio_1') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones` ADD COLUMN `precio_1` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `precio_venta`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'precio_2') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones` ADD COLUMN `precio_2` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `precio_1`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'precio_3') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones` ADD COLUMN `precio_3` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `precio_2`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'precio_default') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones` ADD COLUMN `precio_default` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `precio_3`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- clientes: id de origen para poder reimportar sin duplicar.
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND COLUMN_NAME = 'id_origen') > 0,
  'SELECT 1',
  'ALTER TABLE `clientes` ADD COLUMN `id_origen` INT UNSIGNED NULL DEFAULT NULL AFTER `id`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'clientes'
      AND INDEX_NAME = 'uk_clientes_id_origen') > 0,
  'SELECT 1',
  'CREATE UNIQUE INDEX `uk_clientes_id_origen` ON `clientes` (`id_origen`)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
