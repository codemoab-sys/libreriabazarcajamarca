-- =====================================================================
-- ACTUALIZACION 003 - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
--
-- Costo del producto y trazabilidad de costos:
--   - `productos.costo`         costo promedio ponderado (sin IGV) del stock
--   - `movimientos.costo_*`     costo antes/despues de cada movimiento
--   - `movimientos.costo_unitario` costo unitario del movimiento (base, sin IGV)
--   - `venta_detalle.costo_unitario` costo con que salio el producto
--   - `compra_detalle.valor_unitario` / `.igv` desglose por linea de compra
--
-- El kardex pasa a ser la fuente de verdad del costo: cada movimiento
-- guarda el costo vigente antes y despues, de modo que se puede auditar
-- el valorizacion del inventario en cualquier momento.
--
-- Compatible con MySQL 8.x y MariaDB 10.x. Idempotente.
-- =====================================================================

USE `bdmsramelina`;

SET @db = DATABASE();

-- productos.costo : promedio ponderado sin IGV
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'productos' AND COLUMN_NAME = 'costo') > 0,
  'SELECT 1',
  'ALTER TABLE `productos` ADD COLUMN `costo` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `precio_compra`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- movimientos: costo unitario y costo antes/despues
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'movimientos' AND COLUMN_NAME = 'costo_unitario') > 0,
  'SELECT 1',
  'ALTER TABLE `movimientos` ADD COLUMN `costo_unitario` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `cantidad`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'movimientos' AND COLUMN_NAME = 'costo_anterior') > 0,
  'SELECT 1',
  'ALTER TABLE `movimientos` ADD COLUMN `costo_anterior` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `stock_posterior`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'movimientos' AND COLUMN_NAME = 'costo_posterior') > 0,
  'SELECT 1',
  'ALTER TABLE `movimientos` ADD COLUMN `costo_posterior` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `costo_anterior`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- venta_detalle: costo con que salio el producto
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'venta_detalle' AND COLUMN_NAME = 'costo_unitario') > 0,
  'SELECT 1',
  'ALTER TABLE `venta_detalle` ADD COLUMN `costo_unitario` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `valor_unitario`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- compra_detalle: desglose sin IGV por linea
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle' AND COLUMN_NAME = 'valor_unitario') > 0,
  'SELECT 1',
  'ALTER TABLE `compra_detalle` ADD COLUMN `valor_unitario` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `costo_unitario`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle' AND COLUMN_NAME = 'igv') > 0,
  'SELECT 1',
  'ALTER TABLE `compra_detalle` ADD COLUMN `igv` DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER `valor_unitario`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Valorizacion inicial de los productos existentes:
-- se toma el precio de compra como costo base (sin IGV).
UPDATE `productos`
SET `costo` = ROUND(`precio_compra` / 1.18, 4)
WHERE `costo` = 0 AND `precio_compra` > 0;
