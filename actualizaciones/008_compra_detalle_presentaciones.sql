-- =====================================================================
-- ACTUALIZACION 008 - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
--
-- Unidad de compra por PRESENTACION (practica real: se compra en la
-- unidad del proveedor y el stock se convierte a unidades base).
-- Ej: comprar 5 PAQUETE de papel bond (factor 500) ingresa 2500 hojas
-- al inventario; el costo unitario capturado es POR PAQUETE.
--
-- compra_detalle guarda la presentacion tal cual se capturo; el stock
-- y el kardex siempre usan cantidad x factor (unidades base).
-- NULL en filas antiguas = compra en unidad base (factor 1).
--
-- Compatible con MySQL 8.x y MariaDB 10.x. Idempotente.
-- Ejecutar:
--   mysql -uroot bdmsramelina < actualizaciones/008_compra_detalle_presentaciones.sql
--
-- No elimina datos ni modifica columnas existentes.
-- =====================================================================

USE `bdmsramelina`;

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle'
      AND COLUMN_NAME = 'id_presentacion') > 0,
  'SELECT 1',
  'ALTER TABLE `compra_detalle`
     ADD COLUMN `id_presentacion` INT UNSIGNED NULL DEFAULT NULL
       AFTER `producto_nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle'
      AND COLUMN_NAME = 'presentacion_nombre') > 0,
  'SELECT 1',
  'ALTER TABLE `compra_detalle`
     ADD COLUMN `presentacion_nombre` VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
       NULL DEFAULT NULL AFTER `id_presentacion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_detalle'
      AND COLUMN_NAME = 'factor') > 0,
  'SELECT 1',
  'ALTER TABLE `compra_detalle`
     ADD COLUMN `factor` DECIMAL(12,3) NULL DEFAULT NULL
       AFTER `presentacion_nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
