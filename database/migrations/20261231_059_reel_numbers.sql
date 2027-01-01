-- Números dos Reels: somas por dia e os pedidos que vieram deles. Nada identifica quem assistiu.
CREATE TABLE shop_reel_days (
  reel_id INT UNSIGNED NOT NULL, day DATE NOT NULL, views INT UNSIGNED NOT NULL DEFAULT 0, clicks INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (reel_id, day), CONSTRAINT fk_shop_reel_days_reel FOREIGN KEY (reel_id) REFERENCES shop_reels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE shop_reel_sales (
  order_id INT UNSIGNED NOT NULL, reel_id INT UNSIGNED NOT NULL, total DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (order_id, reel_id), KEY idx_shop_reel_sales_reel (reel_id),
  CONSTRAINT fk_shop_reel_sales_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_reel_sales_reel FOREIGN KEY (reel_id) REFERENCES shop_reels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
