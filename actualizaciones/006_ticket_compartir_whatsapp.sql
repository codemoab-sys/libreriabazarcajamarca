-- Token aleatorio para compartir el PDF del ticket interno con el cliente.
USE `bdmsramelina`;

SET @db = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tickets'
      AND COLUMN_NAME = 'token_compartir') > 0,
  'SELECT 1',
  'ALTER TABLE `tickets`
     ADD COLUMN `token_compartir` CHAR(64) NULL DEFAULT NULL AFTER `ultima_impresion`'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'tickets'
      AND INDEX_NAME = 'uk_tickets_token_compartir') > 0,
  'SELECT 1',
  'CREATE UNIQUE INDEX `uk_tickets_token_compartir` ON `tickets` (`token_compartir`)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
