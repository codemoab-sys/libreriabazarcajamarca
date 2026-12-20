-- =====================================================================
-- ACTUALIZACION 010 - LIBRERIA BAZAR CAJAMARCA E.I.R.L.
--
-- CUENTAS POR PAGAR: pagos parciales de compras a credito.
-- Practica real: la compra a credito se registra y luego se paga en
-- una o varias entregas; el saldo pendiente = total - SUM(pagos).
-- Las compras de CONTADO se consideran pagadas al momento de
-- registrarse (no generan filas aqui).
--
-- Compatible con MySQL 8.x y MariaDB 10.x. Idempotente.
-- Ejecutar:
--   mysql -uroot bdmsramelina < actualizaciones/010_compra_pagos.sql
--
-- No elimina datos ni modifica columnas existentes.
-- =====================================================================

USE `bdmsramelina`;

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'compra_pagos') > 0,
  'SELECT 1',
  'CREATE TABLE `compra_pagos` (
     `id` int unsigned NOT NULL AUTO_INCREMENT,
     `id_compra` int unsigned NOT NULL,
     `fecha` date NOT NULL,
     `monto` decimal(12,2) NOT NULL,
     `metodo` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''EFECTIVO'',
     `referencia` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
     `id_usuario` int unsigned NOT NULL,
     `fecha_alta` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
     PRIMARY KEY (`id`),
     KEY `idx_compra_pagos_compra` (`id_compra`),
     CONSTRAINT `fk_compra_pagos_compra` FOREIGN KEY (`id_compra`)
       REFERENCES `compras` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
