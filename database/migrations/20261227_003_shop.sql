-- Núcleo da loja. Valores em DECIMAL; o PHP calcula em centavos inteiros (Source\Services\Shop\Money).

CREATE TABLE shop_settings (
  name VARCHAR(100) NOT NULL PRIMARY KEY, value TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Credenciais dos conectores, sempre cifradas com APP_KEY.
CREATE TABLE shop_credentials (
  provider VARCHAR(60) NOT NULL PRIMARY KEY, payload TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED NULL, name VARCHAR(120) NOT NULL, slug VARCHAR(140) NOT NULL,
  description VARCHAR(500) NULL, image VARCHAR(255) NULL, position INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_category_slug (slug),
  CONSTRAINT fk_shop_category_parent FOREIGN KEY (parent_id) REFERENCES shop_categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL, slug VARCHAR(200) NOT NULL, subtitle VARCHAR(255) NULL,
  description MEDIUMTEXT NULL, brand VARCHAR(120) NULL, ncm VARCHAR(8) NULL,
  status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft', featured TINYINT(1) NOT NULL DEFAULT 0,
  attributes_json TEXT NULL, size_chart_json TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_product_slug (slug), KEY idx_shop_product_status (status, featured), FULLTEXT KEY ft_shop_product (name, subtitle, description, brand)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_product_categories (
  product_id INT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL, PRIMARY KEY (product_id, category_id), KEY idx_shop_pc_category (category_id),
  CONSTRAINT fk_shop_pc_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_pc_category FOREIGN KEY (category_id) REFERENCES shop_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_product_images (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, path VARCHAR(255) NOT NULL, alt VARCHAR(255) NULL,
  option_value VARCHAR(60) NULL COMMENT 'valor de variação mostrado na foto, como a cor',
  position INT NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_image_product (product_id, position),
  CONSTRAINT fk_shop_image_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Toda venda acontece numa variação. Produto simples tem uma variação sem opções.
-- stock é o físico; reserved são unidades presas em pedidos ainda não pagos. Disponível = stock - reserved.
CREATE TABLE shop_variants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, sku VARCHAR(80) NOT NULL, gtin VARCHAR(14) NULL,
  options_json VARCHAR(500) NOT NULL DEFAULT '{}', price DECIMAL(12,2) NOT NULL, compare_at DECIMAL(12,2) NULL, cost DECIMAL(12,2) NULL,
  stock INT NOT NULL DEFAULT 0, reserved INT NOT NULL DEFAULT 0, weight_g INT UNSIGNED NOT NULL DEFAULT 300,
  length_cm DECIMAL(6,1) NOT NULL DEFAULT 25, width_cm DECIMAL(6,1) NOT NULL DEFAULT 20, height_cm DECIMAL(6,1) NOT NULL DEFAULT 4,
  active TINYINT(1) NOT NULL DEFAULT 1, position INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_variant_sku (sku), KEY idx_shop_variant_product (product_id, active),
  CONSTRAINT fk_shop_variant_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE,
  CONSTRAINT ck_shop_variant_price CHECK (price >= 0), CONSTRAINT ck_shop_variant_reserved CHECK (reserved >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_stock_moves (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, variant_id INT UNSIGNED NOT NULL, quantity INT NOT NULL, reason VARCHAR(40) NOT NULL,
  reference VARCHAR(80) NULL, user_id INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_move_variant (variant_id, id),
  CONSTRAINT fk_shop_move_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_carts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, token_hash CHAR(64) NOT NULL, coupon_code VARCHAR(40) NULL, zipcode CHAR(8) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_cart_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_cart_items (
  cart_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cart_id, variant_id),
  CONSTRAINT fk_shop_ci_cart FOREIGN KEY (cart_id) REFERENCES shop_carts (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_ci_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_coupons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL, type ENUM('percent','fixed','free_shipping') NOT NULL,
  value DECIMAL(12,2) NOT NULL DEFAULT 0, min_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0, starts_at DATETIME NULL, ends_at DATETIME NULL,
  max_uses INT UNSIGNED NULL, max_per_customer INT UNSIGNED NULL, used INT UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_coupon_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NULL, public_token CHAR(40) NOT NULL, checkout_key CHAR(64) NULL,
  channel VARCHAR(30) NOT NULL DEFAULT 'site', external_id VARCHAR(80) NULL, user_id INT UNSIGNED NULL,
  status ENUM('pending','paid','processing','shipped','delivered','cancelled','refunded') NOT NULL DEFAULT 'pending',
  customer_name VARCHAR(200) NOT NULL, customer_email VARCHAR(190) NULL, customer_document VARCHAR(20) NULL, customer_phone VARCHAR(20) NULL,
  ship_zipcode CHAR(8) NULL, ship_street VARCHAR(255) NULL, ship_number VARCHAR(30) NULL, ship_complement VARCHAR(120) NULL,
  ship_district VARCHAR(120) NULL, ship_city VARCHAR(120) NULL, ship_state CHAR(2) NULL,
  subtotal DECIMAL(12,2) NOT NULL, discount DECIMAL(12,2) NOT NULL DEFAULT 0, shipping DECIMAL(12,2) NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL,
  coupon_code VARCHAR(40) NULL, shipping_provider VARCHAR(40) NULL, shipping_service VARCHAR(80) NULL, shipping_label VARCHAR(160) NULL,
  shipping_days INT NULL, tracking_code VARCHAR(80) NULL, tracking_url VARCHAR(255) NULL, customer_note VARCHAR(500) NULL,
  expires_at DATETIME NULL, paid_at DATETIME NULL, shipped_at DATETIME NULL, delivered_at DATETIME NULL, cancelled_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_order_number (number), UNIQUE KEY uq_shop_order_token (public_token), UNIQUE KEY uq_shop_order_checkout (checkout_key),
  UNIQUE KEY uq_shop_order_external (channel, external_id), KEY idx_shop_order_status (status, created_at), KEY idx_shop_order_user (user_id),
  KEY idx_shop_order_email (customer_email),
  CONSTRAINT fk_shop_order_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_order_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NULL, product_id INT UNSIGNED NULL,
  name VARCHAR(180) NOT NULL, sku VARCHAR(80) NOT NULL, options_label VARCHAR(255) NULL, image VARCHAR(255) NULL,
  quantity INT UNSIGNED NOT NULL, unit_price DECIMAL(12,2) NOT NULL, total DECIMAL(12,2) NOT NULL, KEY idx_shop_oi_order (order_id),
  CONSTRAINT fk_shop_oi_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_oi_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_order_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, type VARCHAR(40) NOT NULL, message VARCHAR(500) NOT NULL,
  is_public TINYINT(1) NOT NULL DEFAULT 1, user_id INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_event_order (order_id, id),
  CONSTRAINT fk_shop_event_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, provider VARCHAR(40) NOT NULL, method VARCHAR(30) NOT NULL,
  external_id VARCHAR(120) NULL, idempotency_key CHAR(36) NOT NULL, status ENUM('pending','approved','rejected','cancelled','refunded','expired') NOT NULL DEFAULT 'pending',
  amount DECIMAL(12,2) NOT NULL, pix_code TEXT NULL, redirect_url VARCHAR(500) NULL, detail VARCHAR(255) NULL, expires_at DATETIME NULL, approved_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_payment_external (provider, external_id), UNIQUE KEY uq_shop_payment_idem (idempotency_key), KEY idx_shop_payment_order (order_id),
  CONSTRAINT fk_shop_payment_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_shipping_rates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, states VARCHAR(120) NULL COMMENT 'UFs separadas por vírgula; vazio = Brasil todo',
  max_weight_g INT UNSIGNED NOT NULL DEFAULT 30000, price DECIMAL(12,2) NOT NULL, price_per_kg DECIMAL(12,2) NOT NULL DEFAULT 0, days INT NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1, position INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_channel_listings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, channel VARCHAR(30) NOT NULL, variant_id INT UNSIGNED NOT NULL, external_id VARCHAR(80) NULL,
  external_category VARCHAR(40) NULL, listing_type VARCHAR(40) NULL, price DECIMAL(12,2) NULL, attributes_json TEXT NULL, permalink VARCHAR(255) NULL,
  status ENUM('pending','active','paused','error') NOT NULL DEFAULT 'pending', error VARCHAR(500) NULL, synced_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_listing (channel, variant_id), UNIQUE KEY uq_shop_listing_ext (channel, external_id),
  CONSTRAINT fk_shop_listing_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fila durável das integrações. dedupe_key evita repetir trabalho que já está na fila.
CREATE TABLE shop_jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, type VARCHAR(60) NOT NULL, payload TEXT NOT NULL, dedupe_key VARCHAR(120) NULL,
  status ENUM('pending','running','done','failed') NOT NULL DEFAULT 'pending', attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0, run_at DATETIME NOT NULL,
  error VARCHAR(500) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_job_dedupe (dedupe_key), KEY idx_shop_job_run (status, run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_subscribers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'momento do aceite',
  UNIQUE KEY uq_shop_subscriber (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_rate_limits (
  bucket CHAR(64) NOT NULL PRIMARY KEY, hits INT UNSIGNED NOT NULL, resets_at DATETIME NOT NULL, KEY idx_shop_rate_reset (resets_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
