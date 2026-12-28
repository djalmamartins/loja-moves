-- Vender mais: desconto no Pix, kits, desconto progressivo, avaliações, avise-me e carrinho abandonado.

-- discount soma tudo o que foi abatido. promo_discount e pix_discount dizem quanto veio de cada origem.
-- pix_offer é o que o cliente ganha se pagar no Pix; só vira desconto quando o Pix é aprovado.
ALTER TABLE shop_orders
  ADD COLUMN promo_discount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER discount, ADD COLUMN promo_label VARCHAR(160) NULL AFTER promo_discount,
  ADD COLUMN pix_offer DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER promo_label, ADD COLUMN pix_discount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER pix_offer,
  ADD COLUMN recovered TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'veio do lembrete de carrinho', ADD COLUMN review_asked_at DATETIME NULL;

ALTER TABLE shop_carts
  ADD COLUMN email VARCHAR(190) NULL, ADD COLUMN reminded_at DATETIME NULL, ADD COLUMN recover_hash CHAR(64) NULL, ADD COLUMN recovered TINYINT(1) NOT NULL DEFAULT 0,
  ADD UNIQUE KEY uq_shop_cart_recover (recover_hash), ADD KEY idx_shop_cart_remind (reminded_at, updated_at), ADD KEY idx_shop_cart_email (email);

-- Kit é um conjunto de produtos com desconto. Cada peça continua com a própria variação e o próprio estoque.
CREATE TABLE shop_bundles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL, description VARCHAR(500) NULL, image VARCHAR(255) NULL,
  percent DECIMAL(5,2) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_bundle_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_bundle_items (
  bundle_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, position INT NOT NULL DEFAULT 0, PRIMARY KEY (bundle_id, product_id), KEY idx_shop_bi_product (product_id),
  CONSTRAINT fk_shop_bi_bundle FOREIGN KEY (bundle_id) REFERENCES shop_bundles (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_bi_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Desconto progressivo: a partir de tantas peças ou de tantos reais, na loja toda ou numa categoria.
CREATE TABLE shop_discount_tiers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind ENUM('quantity','subtotal') NOT NULL, minimum DECIMAL(12,2) NOT NULL, percent DECIMAL(5,2) NOT NULL,
  category_id INT UNSIGNED NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_shop_tier_category FOREIGN KEY (category_id) REFERENCES shop_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Só quem recebeu o produto avalia, e a avaliação aparece depois de aprovada no painel.
CREATE TABLE shop_reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, order_id INT UNSIGNED NOT NULL, author VARCHAR(80) NOT NULL,
  rating TINYINT UNSIGNED NOT NULL, body VARCHAR(1500) NULL, reply VARCHAR(800) NULL, status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_review (order_id, product_id), KEY idx_shop_review_product (product_id, status),
  CONSTRAINT ck_shop_review_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_shop_review_product FOREIGN KEY (product_id) REFERENCES shop_products (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_review_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_stock_alerts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, variant_id INT UNSIGNED NOT NULL, email VARCHAR(190) NOT NULL, notified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_shop_alert (variant_id, email), KEY idx_shop_alert_open (notified_at),
  CONSTRAINT fk_shop_alert_variant FOREIGN KEY (variant_id) REFERENCES shop_variants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quem pediu para não receber lembretes. Guarda só o hash do e-mail.
CREATE TABLE shop_mail_optouts (
  email_hash CHAR(64) NOT NULL PRIMARY KEY, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
