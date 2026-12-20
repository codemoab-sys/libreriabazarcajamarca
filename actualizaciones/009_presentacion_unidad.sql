-- =====================================================================
-- ACTUALIZACION 009 - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
--
-- Unidad de medida PROPIA de cada presentacion (boleta/factura NubeFact
-- envia la linea con la presentacion capturada: 1 PAQUETE con unidad
-- PAQ en lugar de 500 NIU). El stock y el kardex siguen en unidades
-- base (cantidad x factor); solo cambia lo que se envia a SUNAT.
--
-- venta_detalle.presentacion_unidad se guarda desnormalizado porque las
-- presentaciones se reemplazan al editar el producto: las ventas
-- historicas conservan la unidad con la que se emitieron.
--
-- Compatible con MySQL 8.x y MariaDB 10.x. Idempotente.
-- Ejecutar:
--   mysql -uroot bdmsramelina < actualizaciones/009_presentacion_unidad.sql
--
-- No elimina datos ni modifica columnas existentes.
-- =====================================================================

USE `bdmsramelina`;

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'producto_presentaciones'
      AND COLUMN_NAME = 'unidad_medida') > 0,
  'SELECT 1',
  'ALTER TABLE `producto_presentaciones`
     ADD COLUMN `unidad_medida` VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
       NOT NULL DEFAULT ''NIU'' AFTER `nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'venta_detalle'
      AND COLUMN_NAME = 'presentacion_unidad') > 0,
  'SELECT 1',
  'ALTER TABLE `venta_detalle`
     ADD COLUMN `presentacion_unidad` VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
       NULL DEFAULT NULL AFTER `presentacion_nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
