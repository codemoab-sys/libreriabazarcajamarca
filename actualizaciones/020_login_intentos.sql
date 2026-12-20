-- ACTUALIZACION 020 - LIMITADOR DE INTENTOS DE INICIO DE SESION
-- Guarda claves HMAC de usuario/IP y timestamps; no almacena nombres ni IPs.
-- Idempotente; solo crea la tabla de control de intentos.
CREATE TABLE IF NOT EXISTS `login_intentos` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `usuario_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `ip_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `creado_en` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_login_intentos_usuario_ip_fecha` (`usuario_hash`, `ip_hash`, `creado_en`),
  KEY `idx_login_intentos_fecha` (`creado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
