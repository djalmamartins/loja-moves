-- Visuais da loja e do checkout: o que está no ar e os guardados. A loja continua lendo shop_settings.
CREATE TABLE shop_looks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, area ENUM('store','checkout') NOT NULL, layout VARCHAR(40) NOT NULL DEFAULT 'padrao', name VARCHAR(60) NOT NULL, data MEDIUMTEXT NOT NULL, live MEDIUMTEXT NULL COMMENT 'o que foi publicado; data pode estar adiante', is_current TINYINT(1) NOT NULL DEFAULT 0,
  revision INT UNSIGNED NOT NULL DEFAULT 1, user_id INT UNSIGNED NULL, published_at DATETIME NULL, updated_at DATETIME NOT NULL, KEY idx_shop_looks_area (area, layout, is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
