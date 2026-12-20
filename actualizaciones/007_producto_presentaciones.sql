-- =====================================================================
-- ACTUALIZACION 007 - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
--
-- Presentaciones por producto (1 a N por producto, opcional).
-- Ej: HOJA BON A4 -> MILLAR (factor 1000), MEDIO MILLAR (factor 500),
--     CUARTO (factor 250); GALLETA RELLENITA no tiene y se comporta
--     exactamente como antes (una sola venta en unidad base).
--
-- Reglas:
--   * El stock sigue siendo UNICO y en unidades base: vender
--     presentacion con factor 1000 descuenta 1000 del stock.
--   * producto_presentaciones.precio_venta INCLUYE IGV (igual que
--     productos.precio_venta).
--   * Compras y kardex siguen en unidades base (sin cambios).
--   * En NubeFact se envia la unidad_medida BASE del producto con la
--     cantidad en unidades base (presentacion x factor).
--   * Un producto SIN presentaciones no usa esta tabla.
--
-- Compatible con MySQL 8.x y MariaDB 10.x. Idempotente.
-- Ejecutar:
--   mysql -uroot bdmsramelina < actualizaciones/007_producto_presentaciones.sql
--
-- No elimina datos ni modifica columnas existentes.
-- =====================================================================

USE `bdmsramelina`;

SET @db = DATABASE();

-- Tabla de presentaciones (opcional por producto)
CREATE TABLE IF NOT EXISTS `producto_presentaciones` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `id_producto` int unsigned NOT NULL,
  `nombre` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `factor` decimal(12,3) NOT NULL DEFAULT '1.000',
  `precio_venta` decimal(12,2) NOT NULL DEFAULT '0.00',
  `orden` tinyint unsigned NOT NULL DEFAULT '0',
  `estado` tinyint(1) NOT NULL DEFAULT '1',
  `fecha_alta` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_presentacion_producto_nombre` (`id_producto`, `nombre`),
  KEY `idx_presentacion_producto` (`id_producto`),
  CONSTRAINT `fk_presentacion_producto` FOREIGN KEY (`id_producto`)
    REFERENCES `productos` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- venta_detalle: registra que presentacion se vendio.
-- NULL en filas historicas = venta en unidad base (factor 1).
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'venta_detalle'
      AND COLUMN_NAME = 'id_presentacion') > 0,
  'SELECT 1',
  'ALTER TABLE `venta_detalle`
     ADD COLUMN `id_presentacion` INT UNSIGNED NULL DEFAULT NULL
       AFTER `unidad_medida`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'venta_detalle'
      AND COLUMN_NAME = 'presentacion_nombre') > 0,
  'SELECT 1',
  'ALTER TABLE `venta_detalle`
     ADD COLUMN `presentacion_nombre` VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
       NULL DEFAULT NULL AFTER `id_presentacion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'venta_detalle'
      AND COLUMN_NAME = 'factor') > 0,
  'SELECT 1',
  'ALTER TABLE `venta_detalle`
     ADD COLUMN `factor` DECIMAL(12,3) NULL DEFAULT NULL
       AFTER `presentacion_nombre`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
