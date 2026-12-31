-- Landing pages: usam o mesmo editor, o mesmo rascunho e as mesmas versões da página inicial. landing_id 0 é a inicial.
CREATE TABLE shop_landings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, slug VARCHAR(80) NULL, active TINYINT(1) NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_landing_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE shop_home_versions ADD COLUMN landing_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER id, DROP KEY idx_shop_home_status, ADD KEY idx_shop_home_status (landing_id, status, id);
