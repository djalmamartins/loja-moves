-- Vídeos em pé enviados pelo painel, mostrados na página inicial e nas landing pages.
CREATE TABLE shop_reels (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(80) NOT NULL DEFAULT '', product_id INT UNSIGNED NULL,
  video VARCHAR(255) NOT NULL, cover VARCHAR(255) NOT NULL DEFAULT '', seconds SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('draft','post') NOT NULL DEFAULT 'draft', sort_order INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL,
  KEY idx_shop_reels_status (status, sort_order), CONSTRAINT fk_shop_reels_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
