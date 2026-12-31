-- Outros produtos do mesmo vídeo. O principal continua em shop_reels.product_id.
CREATE TABLE shop_reel_products (
  reel_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, position TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (reel_id, product_id), KEY idx_shop_reel_products_product (product_id),
  CONSTRAINT fk_shop_reel_products_reel FOREIGN KEY (reel_id) REFERENCES shop_reels (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_reel_products_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
