-- =====================================================================
-- ACTUALIZACION 019 - TIPO DE DOCUMENTO DE VENTA
-- Permite distinguir notas internas de boletas y facturas electronicas.
-- Idempotente y sin eliminar datos.
-- =====================================================================
SET @db = DATABASE();
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'ventas'
      AND COLUMN_NAME = 'tipo_comprobante') > 0,
  'SELECT 1',
  'ALTER TABLE `ventas` ADD COLUMN `tipo_comprobante` VARCHAR(10) NOT NULL DEFAULT ''NOTA'' AFTER `id_caja`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE ventas v
JOIN comprobantes_electronicos ce ON ce.id_venta = v.id
SET v.tipo_comprobante = CASE ce.tipo_de_comprobante
    WHEN 1 THEN 'FACTURA'
    WHEN 2 THEN 'BOLETA'
    ELSE 'NOTA'
END
WHERE ce.tipo_de_comprobante IN (1, 2)
  AND v.tipo_comprobante <> CASE ce.tipo_de_comprobante
    WHEN 1 THEN 'FACTURA'
    WHEN 2 THEN 'BOLETA'
    ELSE 'NOTA'
END;
