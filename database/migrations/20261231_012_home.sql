-- Página inicial montada por seções: o que está no ar, as versões anteriores e o rascunho.
CREATE TABLE shop_home_versions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, status ENUM('draft','published') NOT NULL, page MEDIUMTEXT NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 1,
  user_id INT UNSIGNED NULL, note VARCHAR(120) NULL, updated_at DATETIME NOT NULL, KEY idx_shop_home_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
